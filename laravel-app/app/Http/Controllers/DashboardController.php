<?php

namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use App\Models\DailySalesReport;
use App\Models\EmailSubmission;
use App\Models\InventoryValuationReport;
use App\Models\ProcessingError;
use App\Models\SageSalesReport;
use App\Models\Branch;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isDirector(), 403, 'Branch reports are collected from email. Dashboard access is for directors.');
        if ($user->isDirector()) {
            $calendarFilters = $request->validate([
                'calendar_month' => ['nullable', 'date_format:Y-m'],
                'date' => ['nullable', 'date', 'before_or_equal:today'],
            ]);
            $workbookRefreshFailed = false;
            try {
                Artisan::call('reports:build-workbook');
            } catch (Throwable $exception) {
                report($exception);
                $workbookRefreshFailed = true;
            }
            $workbookPath = 'reports/consolidated.xlsx';
            $workbookExists = Storage::disk('local')->exists($workbookPath);
            $workbookUpdatedAt = $workbookExists
                ? Carbon::createFromTimestamp(Storage::disk('local')->lastModified($workbookPath), config('dsr.timezone'))
                : null;
            $accounts = \App\Models\User::query()->orderBy('role')->orderBy('name')->get();
            $today = now(config('dsr.timezone'));
            $reportDate = isset($calendarFilters['date'])
                ? Carbon::parse($calendarFilters['date'], config('dsr.timezone'))
                : $today->copy()->subDay();
            $calendarMonth = Carbon::createFromFormat('Y-m', $calendarFilters['calendar_month'] ?? $reportDate->format('Y-m'), config('dsr.timezone'))->startOfMonth();
            $calendarStart = $calendarMonth->copy()->startOfWeek(Carbon::MONDAY);
            $calendarEnd = $calendarMonth->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
            $calendarReports = [];
            $recordCalendarReport = function (string $date, string $branch) use (&$calendarReports): void {
                $calendarReports[$date][$branch] = true;
            };
            DailySalesReport::query()->whereBetween('report_date', [$calendarMonth->toDateString(), $calendarMonth->copy()->endOfMonth()->toDateString()])
                ->get(['report_date', 'branch_id'])->each(function (DailySalesReport $report) use ($recordCalendarReport): void {
                    $recordCalendarReport($report->report_date->toDateString(), $report->branch->code);
                });
            Report::query()->whereBetween('date', [$calendarMonth->toDateString(), $calendarMonth->copy()->endOfMonth()->toDateString()])
                ->get(['date', 'branch'])->each(function (Report $report) use ($recordCalendarReport): void {
                    $recordCalendarReport($report->date->toDateString(), $report->branch);
                });
            EmailSubmission::query()->whereBetween('message_date', [$calendarMonth->toDateString(), $calendarMonth->copy()->endOfMonth()->endOfDay()])
                ->whereHas('attachments.reportType', fn ($query) => $query->where('key', 'daily_sales_return'))
                ->with('staff.branch:id,code')
                ->get(['id', 'staff_id', 'message_date'])->each(function (EmailSubmission $submission) use ($recordCalendarReport): void {
                    $branch = $submission->staff?->branch;
                    if ($branch) {
                        $recordCalendarReport($submission->message_date->toDateString(), $branch->code);
                    }
                });
            $calendarDays = collect();
            for ($day = $calendarStart->copy(); $day->lte($calendarEnd); $day->addDay()) {
                $calendarDays->push($day->copy());
            }
            $previousCalendarMonth = $calendarMonth->copy()->subMonth()->format('Y-m');
            $nextCalendarMonth = $calendarMonth->copy()->addMonth()->format('Y-m');
            $calendarOpen = $request->boolean('calendar_open');
            $calendarBranchCount = Branch::query()->where('active', true)->where('expected_daily_submission', true)->count();
            $branches = Branch::query()->where('active', true)->where('expected_daily_submission', true)
                ->when($reportDate->isSunday(), fn ($query) => $query->where('code', 'VIL'))
                ->orderBy('name')->get();
            $sageProjectCodes = SageSalesReport::query()->whereDate('date_from', $reportDate->toDateString())
                ->whereDate('date_to', $reportDate->toDateString())->pluck('project_code')
                ->map(fn ($code) => mb_strtolower(trim((string) $code)))->all();
            $reportStatuses = $branches->map(function (Branch $branch) use ($reportDate, $sageProjectCodes): array {
                $parsed = DailySalesReport::query()->where('branch_id', $branch->id)
                    ->whereDate('report_date', $reportDate->toDateString())->exists();
                $legacy = Report::query()->where('branch', $branch->code)
                    ->whereDate('date', $reportDate->toDateString())->exists();
                $emailed = EmailSubmission::query()->whereDate('message_date', $reportDate->toDateString())
                    ->whereHas('staff', fn ($query) => $query->where('branch_id', $branch->id))
                    ->whereHas('attachments.reportType', fn ($query) => $query->where('key', 'daily_sales_return'))
                    ->exists();
                $branchLabels = array_map(fn ($label) => mb_strtolower(trim((string) $label)), array_merge([$branch->code, $branch->name], $branch->aliases ?? []));
                $sageReceived = count(array_intersect($branchLabels, $sageProjectCodes)) > 0;
                return ['branch' => $branch, 'received' => $parsed || $legacy || $emailed, 'sage_received' => $sageReceived];
            });

            return view('director-dashboard', compact('user', 'workbookExists', 'workbookUpdatedAt', 'workbookRefreshFailed', 'accounts', 'branches', 'reportStatuses', 'today', 'reportDate', 'calendarMonth', 'calendarDays', 'calendarReports', 'previousCalendarMonth', 'nextCalendarMonth', 'calendarBranchCount', 'calendarOpen'));
        }
        $filters=$request->validate(['date'=>['nullable','date'],'branch'=>['nullable','string','in:'.implode(',',array_keys(config('dsr.branches')))],'report_type'=>['nullable','in:all,legacy,daily_sales_return,inventory_valuation,sage_sales_analysis']]);
        $date = Carbon::parse($filters['date'] ?? now(config('dsr.timezone'))->toDateString())->toDateString();
        $reportType=$filters['report_type']??'all';
        $month = substr($date, 0, 7);
        $allBranches = config('dsr.branches');
        $branches = $user->isDirector() ? $allBranches : [$user->branch => $allBranches[$user->branch] ?? 0];
        $selectedBranch = $filters['branch']??null;
        if ($user->isDirector() && $selectedBranch && array_key_exists($selectedBranch, $branches)) $branches = [$selectedBranch => $branches[$selectedBranch]];
        $branchIds = \App\Models\Branch::whereIn('code', array_keys($branches))->pluck('id');
        $reports = in_array($reportType,['all','legacy'],true) ? Report::query()->whereIn('branch', array_keys($branches))->whereBetween('date', [$month.'-01', $date])->orderBy('date')->orderBy('branch')->get() : collect();
        $todayReports = $reports->filter(fn ($report) => $report->date->toDateString() === $date)->values();
        $parsedReports = in_array($reportType,['all','daily_sales_return'],true) ? DailySalesReport::with('branch')->whereIn('branch_id', $branchIds)->whereBetween('report_date', [$month.'-01', $date])->get() : collect();
        $parsedToday = $parsedReports->filter(fn ($report) => $report->report_date->toDateString() === $date);
        $inboxToday = EmailSubmission::whereDate('message_date', $date)->whereHas('staff', fn ($staff) => $staff->whereIn('branch_id',$branchIds))->count();
        $openExceptions = $user->isDirector() ? ProcessingError::where('status', 'open')->count() : 0;
        $latestInventory = in_array($reportType,['all','inventory_valuation'],true) ? InventoryValuationReport::whereDate('report_date','<=',$date)->latest('snapshot_at')->first() : null;
        $sageReports = in_array($reportType,['all','sage_sales_analysis'],true) ? SageSalesReport::whereDate('created_at','>=',$month.'-01')->whereDate('created_at','<=',$date)->get() : collect();
        $dailyGp = $todayReports->sum(fn ($report) => (float) $report->gp);
        $target = array_sum($branches);

        $history = $user->isDirector() ? DB::table('report_history')->join('users', 'users.id', '=', 'report_history.changed_by')
            ->whereIn('report_history.branch', array_keys(config('dsr.branches')))
            ->whereBetween('report_history.date', [$month.'-01', $date])
            ->orderByDesc('report_history.changed_at')->limit(100)
            ->select('report_history.*', 'users.username as changed_by_name')->get() : collect();

        return view('dashboard', [
            'user' => $user, 'date' => $date, 'month' => $month, 'branches' => $branches,
            'reports' => $reports, 'todayReports' => $todayReports, 'dailyGp' => $dailyGp,
            'target' => $target, 'monthGp' => $reports->sum(fn ($report) => (float) $report->gp),
            'monthDevices' => $reports->sum(fn ($report) => count($report->devices ?? [])),
            'missing' => array_diff(array_keys($branches), $todayReports->pluck('branch')->all()),
            'parsedReports' => $parsedReports, 'parsedToday' => $parsedToday,
            'importedSalesToday' => $parsedToday->sum(fn ($report) => (float) $report->grand_total_sales),
            'importedSalesMonth' => $parsedReports->sum(fn ($report) => (float) $report->grand_total_sales),
            'inboxToday' => $inboxToday, 'openExceptions' => $openExceptions,
            'latestInventory' => $latestInventory,
            'selectedBranch' => $selectedBranch,
            'allBranches' => $allBranches,
            'reportType' => $reportType, 'sageReports' => $sageReports,
            'sageSales' => $sageReports->sum(fn($report)=>(float)$report->total_sales_amount),
            'sageProfit' => $sageReports->sum(fn($report)=>(float)$report->total_profit),
            'accounts' => $user->isDirector() ? \App\Models\User::orderBy('role')->orderBy('name')->get() : collect(),
            'history' => $history,
        ]);
    }
}
