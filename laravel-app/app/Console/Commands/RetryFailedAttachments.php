<?php

namespace App\Console\Commands;

use App\Models\EmailAttachment;
use App\Services\Reports\AttachmentIngestionService;
use Illuminate\Console\Command;
use Throwable;

class RetryFailedAttachments extends Command
{
    protected $signature = 'reports:retry-attachments
        {--sender= : Only attachments from this sender email address}
        {--since= : Only emails received on or after this date (YYYY-MM-DD)}';
    protected $description = 'Reprocess failed and unsupported report attachments, as the Retry button does';

    public function handle(AttachmentIngestionService $ingestion): int
    {
        $query = EmailAttachment::query()->whereIn('status', ['queued', 'failed', 'unsupported'])->with('submission');
        if ($sender = $this->option('sender')) {
            $query->whereHas('submission', fn ($q) => $q->whereRaw('lower(sender_email) = ?', [strtolower(trim($sender))]));
        }
        if ($since = $this->option('since')) {
            $query->whereHas('submission', fn ($q) => $q->where('message_date', '>=', $since));
        }

        $attachments = $query->orderBy('id')->get();
        if ($attachments->isEmpty()) {
            $this->info('No failed or unsupported attachments match.');
            return self::SUCCESS;
        }

        $results = [];
        foreach ($attachments as $attachment) {
            $attachment->update(['status' => 'queued', 'processed_at' => null]);
            try {
                $ingestion->process($attachment->fresh());
                $attachment->errors()->where('status', 'open')->update(['status' => 'resolved', 'resolved_at' => now()]);
            } catch (Throwable $exception) {
                $attachment->update(['status' => 'failed']);
                $this->warn("#{$attachment->id}: ".$exception->getMessage());
            }
            $fresh = $attachment->fresh();
            $results[$fresh->status] = ($results[$fresh->status] ?? 0) + 1;
            $this->line("#{$fresh->id} {$fresh->original_filename} -> {$fresh->status}");

            $submission = $attachment->submission;
            if ($submission) {
                $hasFailures = $submission->attachments()->whereIn('status', ['failed', 'unsupported'])->exists();
                $hasReview = $submission->attachments()->whereIn('status', ['review', 'duplicate'])->exists();
                $hasOpenErrors = $submission->errors()->where('status', 'open')->exists();
                $submission->update([
                    'status' => $hasFailures ? 'failed' : ($hasReview || $hasOpenErrors ? 'needs_review' : 'processed'),
                    'processed_at' => $hasFailures ? null : now(),
                    'last_error' => null,
                ]);
            }
        }

        $this->info('Done. '.json_encode($results));
        if (($results['processed'] ?? 0) + ($results['review'] ?? 0) > 0) {
            $this->info('Rebuilding the workbook...');
            \Illuminate\Support\Facades\Artisan::call('reports:build-workbook', [], $this->output);
        }
        return self::SUCCESS;
    }
}
