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
        if (!$recipients) {
            $this->warn('Workbook email skipped: DSR_REPORT_EMAILS is not configured.');
            return self::SUCCESS;
        }

        $path = 'reports/consolidated.xlsx';
        if (Artisan::call('reports:build-workbook') !== self::SUCCESS) {
            $this->error('Workbook email failed because the workbook could not be built.');
            return self::FAILURE;
        }

        $reportDate = now(config('dsr.timezone'))->subDay();
        $filename = $reportDate->format('dmy').' DSR.xlsx';

        try {
            Mail::raw('Attached is the daily sales report for '.$reportDate->format('d F Y').'.', function (Message $message) use ($recipients, $path, $filename, $reportDate): void {
                $message->to($recipients)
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

        $this->info('Daily workbook emailed to '.implode(', ', $recipients).'.');
        return self::SUCCESS;
    }
}
