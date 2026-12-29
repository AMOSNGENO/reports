<?php

namespace App\Console\Commands;

use App\Models\EmailAttachment;
use App\Models\EmailSubmission;
use App\Support\MimeHeader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Webklex\PHPIMAP\ClientManager;

class RefetchMissingAttachments extends Command
{
    protected $signature = 'reports:refetch-attachments
        {--sender= : Only emails from this sender email address}
        {--since= : Only emails received on or after this date (YYYY-MM-DD)}
        {--no-retry : Only restore the files; do not reprocess them}';
    protected $description = 'Download again from the mailbox any saved attachment whose file is missing from storage, then reprocess it';

    public function handle(): int
    {
        $sender = strtolower(trim((string) $this->option('sender')));
        $since = $this->option('since') ? Carbon::parse($this->option('since'))->startOfDay() : null;

        $missing = EmailAttachment::query()->with('submission')
            ->whereIn('status', ['queued', 'failed', 'unsupported'])
            ->when($sender !== '', fn ($q) => $q->whereHas('submission', fn ($s) => $s->whereRaw('lower(sender_email) = ?', [$sender])))
            ->when($since, fn ($q) => $q->whereHas('submission', fn ($s) => $s->where('message_date', '>=', $since)))
            ->get()
            ->filter(fn ($a) => !is_file(Storage::disk('local')->path($a->storage_path)));

        if ($missing->isEmpty()) {
            $this->info('No missing attachment files match.');
        } else {
            $this->info($missing->count().' attachment file(s) missing. Searching the mailbox...');
            $this->restore($missing, $sender, $since);
        }

        if (!$this->option('no-retry')) {
            $options = array_filter(['--sender' => $sender ?: null, '--since' => $this->option('since') ?: null]);
            Artisan::call('reports:retry-attachments', $options, $this->output);
        }
        return self::SUCCESS;
    }

    private function restore($missing, string $sender, ?Carbon $since): void
    {
        $bySubmission = $missing->groupBy('email_submission_id');
        $hashes = $missing->pluck('email_submission_id', 'submission.message_id_hash')->filter();

        $client = (new ClientManager(config('imap')))->account('company_reporting');
        $client->connect();
        $restored = 0;
        try {
            $folder = $client->getFolderByName(config('imap.folder', 'INBOX'));
            if (!$folder) throw new \RuntimeException('IMAP folder was not found.');
            $query = $folder->messages()->leaveUnread();
            if ($sender !== '') $query->whereFrom($sender);
            if ($since) $query->whereSince($since);
            else $query->whereSince(Carbon::parse($missing->min(fn ($a) => $a->submission?->message_date ?? now()))->subDay());

            foreach ($query->get() as $message) {
                $messageId = trim((string) $message->getMessageId());
                $submissionId = $messageId !== '' ? ($hashes[hash('sha256', mb_strtolower($messageId))] ?? null) : null;
                if (!$submissionId) {
                    $submissionId = EmailSubmission::where('mailbox_uid', (int) $message->getUid())->whereIn('id', $bySubmission->keys())->value('id');
                }
                if (!$submissionId) continue;

                foreach ($message->getAttachments() as $part) {
                    $content = (string) $part->getContent();
                    $sha = hash('sha256', $content);
                    $name = MimeHeader::decode((string) ($part->name ?: $part->filename ?: ''));
                    $target = $bySubmission[$submissionId]->first(fn ($a) => $a->sha256 === $sha)
                        ?? $bySubmission[$submissionId]->first(fn ($a) => MimeHeader::decode($a->original_filename) === $name);
                    if (!$target || is_file(Storage::disk('local')->path($target->storage_path))) continue;
                    Storage::disk('local')->put($target->storage_path, $content);
                    $restored++;
                    $this->line("Restored #{$target->id} {$name}");
                }
            }
        } catch (Throwable $exception) {
            $this->error('Mailbox search failed: '.$exception->getMessage());
        } finally {
            $client->disconnect();
        }
        $this->info("Restored {$restored} of {$missing->count()} file(s).");
    }
}
