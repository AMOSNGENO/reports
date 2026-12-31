<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\DailySalesReport;
use App\Models\EmailSubmission;
use App\Models\Report;
use App\Models\Staff;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class RemindMissingBranchReports extends Command
{
    protected $signature = 'reports:remind-missing
        {--date= : Report date to check (YYYY-MM-DD); defaults to today in the reporting timezone}
        {--branch= : Only this branch code, e.g. eCOM}
        {--test-to= : Send a test copy of the reminder to this address only; nothing is logged and branch staff are not emailed}';
    protected $description = 'At 10 p.m., remind expected branches that have not yet sent today\'s daily sales report';

    public function handle(): int
    {
        $timezone = config('dsr.timezone');
        $reportDate = $this->option('date')
            ? Carbon::parse($this->option('date'), $timezone)->startOfDay()
            : now($timezone)->startOfDay();
        $dueDate = $reportDate->copy();
        $date = $reportDate->toDateString();

        $branches = Branch::query()->where('active', true)->where('expected_daily_submission', true)
            ->when($this->option('branch'), fn ($query, $code) => $query->whereRaw('lower(code) = ?', [mb_strtolower(trim($code))]))
            ->when($reportDate->isSunday() && !$this->option('test-to'), fn ($query) => $query->where('code', 'VIL'))
            ->orderBy('code')->get();
        $sent = 0;
        $testTo = $this->option('test-to') ? mb_strtolower(trim($this->option('test-to'))) : null;
        if ($testTo !== null && $branches->isEmpty()) {
            $this->error('No active branch matches --branch='.$this->option('branch').'.');
            return self::FAILURE;
        }

        foreach ($branches as $branch) {
            if ($testTo !== null) {
                try {
                    $this->sendReminder($branch, collect([$testTo]), $reportDate, $dueDate, true);
                    $this->info("{$branch->code}: test reminder sent to {$testTo}.");
                    $sent++;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error("{$branch->code}: test reminder failed: {$exception->getMessage()}");
                }
                continue;
            }
            $parsed = DailySalesReport::query()->where('branch_id', $branch->id)->whereDate('report_date', $date)->exists();
            $legacy = Report::query()->where('branch', $branch->code)->whereDate('date', $date)->exists();
            $emailed = EmailSubmission::query()->whereDate('message_date', $reportDate->toDateString())
                ->whereHas('staff', fn ($query) => $query->where('branch_id', $branch->id))
                ->whereHas('attachments.reportType', fn ($query) => $query->where('key', 'daily_sales_return'))
                ->exists();
            if ($parsed || $legacy || $emailed) {
                $this->line("{$branch->code}: report received.");
                continue;
            }
            if (DB::table('report_reminder_logs')->where('branch_id', $branch->id)->whereDate('report_date', $date)->exists()) {
                $this->line("{$branch->code}: reminder already sent.");
                continue;
            }

            $recipients = Staff::query()->where('branch_id', $branch->id)->where('active', true)
                ->where('expected_daily_submission', true)->pluck('email')
                ->map(fn ($email) => mb_strtolower(trim($email)))->filter()->unique()->values();
            if ($recipients->isEmpty()) {
                $recipients = Staff::query()->where('branch_id', $branch->id)->where('active', true)
                    ->where('is_business_unit_leader', true)->pluck('email')
                    ->map(fn ($email) => mb_strtolower(trim($email)))->filter()->unique()->values();
            }
            if ($recipients->isEmpty()) {
                $this->warn("{$branch->code}: no active reminder recipients are mapped; skipped.");
                continue;
            }

            try {
                $this->sendReminder($branch, $recipients, $reportDate, $dueDate);
                DB::table('report_reminder_logs')->insert([
                    'branch_id' => $branch->id,
                    'report_date' => $date,
                    'recipients' => json_encode($recipients->all(), JSON_THROW_ON_ERROR),
                    'sent_at' => now($timezone),
                    'created_at' => now($timezone),
                    'updated_at' => now($timezone),
                ]);
                $sent++;
                $this->info("{$branch->code}: reminder sent to {$recipients->count()} recipient(s).");
            } catch (Throwable $exception) {
                report($exception);
                $this->error("{$branch->code}: reminder failed: {$exception->getMessage()}");
            }
        }

        $this->info("Completed: {$sent} reminder(s) sent for report date {$date} (due {$dueDate->toDateString()}).");
        return self::SUCCESS;
    }

    private function sendReminder(Branch $branch, $recipients, \DateTimeInterface $reportDate, \DateTimeInterface $dueDate, bool $test = false): void
    {
        Mail::raw(
            "This is a reminder that the {$branch->code} branch daily sales report for {$reportDate->format('d M Y')} has not been received yet. Please send it now: it is due by 11:59 PM EAT on {$dueDate->format('d M Y')}, and reports received before 10:30 PM are included in tonight's management report.\n\nThis reminder is sent automatically by ".config('dsr.company').'.',
            function ($message) use ($recipients, $branch, $reportDate, $test): void {
                $message->to($recipients->all())
                    ->subject(($test ? '[TEST] ' : '')."Reminder: send today's daily sales report: {$branch->code} · {$reportDate->format('d M Y')}");
            },
        );
    }
}
