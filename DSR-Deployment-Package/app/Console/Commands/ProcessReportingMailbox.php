<?php

namespace App\Console\Commands;

use App\Services\Mail\ReportingInboxProcessor;
use Illuminate\Console\Command;
use Throwable;

class ProcessReportingMailbox extends Command
{
    protected $signature = 'reports:process-inbox';
    protected $description = 'Fetch and process new report emails from the configured company IMAP mailbox';

    public function handle(ReportingInboxProcessor $processor): int
    {
        try {
            $counts = $processor->run();
            $this->info('Inbox checked. '.json_encode($counts));
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Inbox processing failed: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
