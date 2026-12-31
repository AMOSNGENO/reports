<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EmailDailyWorkbook extends Command
{
    protected $signature = 'reports:email-workbook';

    protected $description = 'Email the latest daily sales workbook to the configured recipients';

    public function handle(): int
    {
        $recipients = config('reporting.daily_workbook_recipients', []);
        $cc = array_values(array_diff(config('reporting.daily_workbook_cc', []), $recipients));
        if (!$recipients) {
            $this->warn('Workbook email skipped: DSR_REPORT_EMAILS is not configured.');
            return self::SUCCESS;
        }

        $path = 'reports/consolidated.xlsx';
        if (Artisan::call('reports:build-workbook') !== self::SUCCESS) {
            $this->error('Workbook email failed because the workbook could not be built.');
            return self::FAILURE;
        }

        // Sent at 10:30 p.m. for the same day's reports, so it carries today's date.
        $reportDate = now(config('dsr.timezone'));
        $filename = $reportDate->format('ymd').' DSR.xlsx';

        try {
            Mail::raw('Attached is the daily sales report for '.$reportDate->format('d F Y').'.', function (Message $message) use ($recipients, $cc, $path, $filename, $reportDate): void {
                $message->to($recipients);
                if ($cc) $message->cc($cc);
                $message
                    ->subject('Daily Sales Report - '.$reportDate->format('d F Y'))
                    ->attach(Storage::disk('local')->path($path), [
                        'as' => $filename,
                        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]);
            });
        } catch (Throwable $exception) {
            Log::error('Daily workbook email failed.', ['error' => $exception->getMessage()]);
            $this->error('Workbook email failed. Check storage/logs/laravel.log for details.');
            return self::FAILURE;
        }

        $this->info('Daily workbook emailed to '.implode(', ', $recipients).($cc ? ' (cc '.implode(', ', $cc).')' : '').'.');
        return self::SUCCESS;
    }
}
