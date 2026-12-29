<?php

namespace App\Services\Mail;

use App\Models\EmailAttachment;
use App\Models\EmailSubmission;
use App\Models\ProcessingError;
use App\Models\Staff;
use App\Services\Reports\AttachmentIngestionService;
use App\Services\Reports\UnsupportedReportAttachment;
use App\Support\MimeHeader;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use Webklex\PHPIMAP\ClientManager;

class ReportingInboxProcessor
{
    public function __construct(private readonly AttachmentIngestionService $ingestion) {}

    public function run(): array
    {
        $config = config('imap.accounts.company_reporting');
        if (empty($config['host']) || empty($config['username']) || empty($config['password'])) {
            throw new \RuntimeException('IMAP is not configured. Set IMAP_HOST, IMAP_USERNAME and IMAP_PASSWORD in the server environment.');
        }

        $mailbox = env('REPORTING_MAILBOX', 'auto@tricom.co.ke');
        $folderName = config('imap.folder', 'INBOX');
        $client = (new ClientManager(config('imap')))->account('company_reporting');
        $client->connect();
        $folder = $client->getFolderByName($folderName);
        if (!$folder) throw new \RuntimeException("IMAP folder '{$folderName}' was not found.");

        $counts = ['seen' => 0, 'processed' => 0, 'review' => 0, 'failed' => 0, 'attachments' => 0, 'workbook_updated' => false];
        $reportDataChanged = false;
        try {
            // auto@tricom.co.ke is the dedicated reporting mailbox. Accept
            // reports with any subject (including a blank one); branch and
            // report type are determined from the attachment contents.
            $query = $folder->messages()->whereUnseen();
            $messages = $query->paginate(max(1, config('imap.max_messages_per_run', 100)), 1)->items();
            foreach ($messages as $message) {
                $counts['seen']++;
                try {
                    $result = $this->processMessage($message, $mailbox, $folderName);
                    $counts['attachments'] += $result['attachments'];
                    $reportDataChanged = $reportDataChanged || $result['report_data_changed'];
                    if ($result['failed']) {
                        $counts['failed']++;
                        // Leave the attachments in the admin retry queue without reprocessing them every poll.
                        $message->setFlag('Seen');
                        continue;
                    }
                    $message->setFlag('Seen');
                    if ($result['review']) $counts['review']++;
                    else $counts['processed']++;
                } catch (Throwable $exception) {
                    $counts['failed']++;
                    Log::error('Mailbox message processing failed.', ['error' => $exception->getMessage()]);
                }
            }
        } finally {
            $client->disconnect();
        }

        // Build the downloadable workbook as soon as an attachment has produced
        // report data. This keeps local inbox processing useful even when the
        // Laravel scheduler is not running as a separate background process.
        if ($reportDataChanged) {
            try {
                $exitCode = Artisan::call('reports:build-workbook');
                if ($exitCode === 0) {
                    $counts['workbook_updated'] = true;
                } else {
                    Log::error('Workbook rebuild after inbox processing failed.', [
                        'exit_code' => $exitCode,
                        'output' => Artisan::output(),
                    ]);
                }
            } catch (Throwable $exception) {
                Log::error('Workbook rebuild after inbox processing failed.', ['error' => $exception->getMessage()]);
            }
        }

        return $counts;
    }

    private function processMessage($message, string $mailbox, string $folder): array
    {
        $messageId = trim((string) $message->getMessageId());
        $uid = (int) $message->getUid();
        $existing = EmailSubmission::query()->where(function ($query) use ($messageId, $mailbox, $folder, $uid) {
            if ($messageId !== '') $query->where('message_id_hash', hash('sha256', mb_strtolower($messageId)));
            else $query->where('mailbox', $mailbox)->where('folder', $folder)->where('mailbox_uid', $uid);
        })->first();

        if ($existing && in_array($existing->status, ['processed', 'processed_with_errors', 'needs_review'], true)) {
            return ['attachments' => 0, 'failed' => false, 'review' => $existing->status !== 'processed', 'report_data_changed' => false];
        }

        $senderRaw = (string) $message->getFrom();
        preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $senderRaw, $senderMatch);
        $sender = mb_strtolower($senderMatch[0] ?? trim($senderRaw));
        $staff = filter_var($sender, FILTER_VALIDATE_EMAIL) ? Staff::whereRaw('LOWER(email) = ?', [$sender])->where('active', true)->first() : null;
        $date = null;
        try { $date = $message->getDate()->toDate()->toDateTimeString(); } catch (Throwable) { }
        $recipients = [];
        foreach (['To', 'Cc', 'Bcc'] as $header) {
            try {
                foreach ($message->{'get'.$header}()->toArray() as $value) {
                    preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) $value, $matches);
                    $recipients = array_merge($recipients, $matches[0] ?? []);
                }
            } catch (Throwable) { }
        }

        $submission = $existing ?: new EmailSubmission();
        $submission->fill([
            'mailbox' => $mailbox, 'folder' => $folder, 'mailbox_uid' => $uid,
            'message_id' => $messageId ?: null,
            'message_id_hash' => $messageId ? hash('sha256', mb_strtolower($messageId)) : null,
            'staff_id' => $staff?->id, 'sender_email' => $sender ?: 'unknown',
            'recipients' => array_values(array_unique($recipients)),
            'subject' => mb_substr(MimeHeader::decode((string) $message->getSubject()), 0, 998),
            'message_date' => $date, 'body_excerpt' => mb_substr(strip_tags((string) $message->getTextBody()), 0, 5000),
            'status' => 'processing', 'attempt_count' => ($submission->attempt_count ?? 0) + 1,
            'last_error' => null,
        ])->save();

        // Sender mappings enrich reporting metadata but are not required when
        // the attachment itself identifies its branch and report type.
        $review = false;
        $attachments = $message->getAttachments();
        if ($attachments->isEmpty()) {
            $this->recordError($submission, null, 'attachment_detection', 'NoAttachment', 'Email contains no attachments.');
            $submission->update(['status' => 'needs_review', 'processed_at' => now()]);
            return ['attachments' => 0, 'failed' => false, 'review' => true, 'report_data_changed' => false];
        }

        $count = 0; $failed = false; $reportDataChanged = false;
        foreach ($attachments as $part) {
            $filename = MimeHeader::decode((string) ($part->name ?: $part->filename ?: 'unnamed-attachment'));
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $content = (string) $part->getContent();
            $limit = max(1, (int) config('imap.max_attachment_mb', 25)) * 1024 * 1024;
            if (strlen($content) > $limit) {
                $this->recordError($submission, null, 'attachment_size', 'AttachmentTooLarge', "Attachment '{$filename}' exceeds the configured size limit.");
                $review = true; $count++;
                continue;
            }

            $storagePath = 'mail-attachments/'.now()->format('Y/m').'/'.Str::uuid().($extension ? '.'.$extension : '.bin');
            Storage::disk('local')->put($storagePath, $content);
            $sha = hash('sha256', $content);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: null;
            $attachment = EmailAttachment::where('email_submission_id', $submission->id)->where('sha256', $sha)->first();
            if (!$attachment) {
                $attachment = EmailAttachment::create([
                    'email_submission_id' => $submission->id, 'original_filename' => mb_substr($filename, 0, 255),
                    'mime_type' => $mime, 'size_bytes' => strlen($content), 'sha256' => $sha,
                    'storage_path' => $storagePath, 'status' => 'queued',
                ]);
            } else {
                Storage::disk('local')->delete($storagePath);
            }
            $count++;

            try {
                $this->ingestion->process($attachment->fresh());
                $status = $attachment->fresh()->status;
                $reportDataChanged = $reportDataChanged || in_array($status, ['processed', 'review'], true);
                $review = $review || in_array($status, ['review', 'duplicate', 'unsupported'], true);
            } catch (UnsupportedReportAttachment $exception) {
                $attachment->update(['status' => 'unsupported']);
                $this->recordError($submission, $attachment, 'attachment_classification', class_basename($exception), $exception->getMessage());
                $review = true;
            } catch (Throwable $exception) {
                $failed = true; $review = true;
                $attachment->update(['status' => 'failed']);
                $this->recordError($submission, $attachment, 'attachment_parsing', class_basename($exception), $exception->getMessage());
            }
        }

        $submission->update([
            'status' => $failed ? 'failed' : ($review ? 'processed_with_errors' : 'processed'),
            'processed_at' => $failed ? null : now(),
        ]);
        return ['attachments' => $count, 'failed' => $failed, 'review' => $review, 'report_data_changed' => $reportDataChanged];
    }

    private function recordError(EmailSubmission $submission, ?EmailAttachment $attachment, string $stage, string $class, string $message): void
    {
        $error = ProcessingError::where('email_attachment_id', $attachment?->id)
            ->where('email_submission_id', $submission->id)->where('stage', $stage)->where('status', 'open')->first();
        if ($error) {
            $error->update(['attempts' => $error->attempts + 1, 'last_attempt_at' => now(), 'message' => mb_substr($message, 0, 60000)]);
        } else {
            ProcessingError::create([
                'email_submission_id' => $submission->id, 'email_attachment_id' => $attachment?->id,
                'stage' => $stage, 'status' => 'open', 'error_class' => $class,
                'message' => mb_substr($message, 0, 60000), 'attempts' => 1, 'last_attempt_at' => now(),
            ]);
        }
    }
}
