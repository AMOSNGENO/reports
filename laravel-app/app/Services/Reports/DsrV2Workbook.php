<?php

namespace App\Services\Reports;

use App\Models\DailySalesReport;
use App\Models\SageSalesReport;
use App\Models\Branch;
use App\Models\Report;
use Carbon\CarbonPeriod;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class DsrV2Workbook
{
    private const BRANCH_COLUMNS = [
        'BOU' => 'B', 'VIL' => 'C', 'CHE' => 'D', 'CHS' => 'E', 'JEE' => 'F',
        'IKI' => 'G', 'KWA' => 'H', 'MOM' => 'I', 'NAK' => 'J', 'eCOM' => 'K',
    ];

    private const GP_COLUMNS = [
        'BOU' => 'C', 'VIL' => 'E', 'CHE' => 'G', 'CHS' => 'I', 'JEE' => 'K',
        'IKI' => 'M', 'KWA' => 'O', 'MOM' => 'Q', 'NAK' => 'S', 'eCOM' => 'U',
    ];

    private const NIL_COLOR = 'FFFF0000';
    private const SUNDAY_COLOR = 'FF0070C0';

    public function generate(?string $from = null, ?string $to = null): Spreadsheet
    {
        $uploadedBaseline = 'reports/source-baseline.xlsx';
        $template = Storage::disk('local')->exists($uploadedBaseline)
            ? Storage::disk('local')->path($uploadedBaseline)
            : resource_path('templates/dsr-v2-template.xlsx');
        if (!is_file($template)) {
            throw new RuntimeException('The DSR v2 Excel template is missing.');
        }

        $workbook = IOFactory::load($template);
        $sales = $workbook->getSheetByName('Sales');
        $gp = $workbook->getSheetByName('GP');
        $analysis = $workbook->getSheetByName('Analysis');
        if (!$sales || !$gp || !$analysis) {
            throw new RuntimeException('The DSR v2 template must contain Sales, GP and Analysis sheets.');
        }

        $today = now(config('dsr.timezone'))->startOfDay();
        $rangeExport = $from !== null && $to !== null;
        $monthStart = $rangeExport ? Carbon::parse($from, config('dsr.timezone'))->startOfDay() : $today->copy()->startOfMonth();
        $monthEnd = $rangeExport ? Carbon::parse($to, config('dsr.timezone'))->startOfDay() : $today->copy()->endOfMonth();
        $reportDate = $today->copy()->subDay();
        $activeBranches = Branch::query()->where('active', true)->get()->keyBy('code');
        $dailyReports = $this->latestReports();
        $sageReports = SageSalesReport::query()
            ->whereDate('date_from', '>=', $monthStart->toDateString())
            ->whereDate('date_to', '<=', $monthEnd->toDateString())
            ->with('items')->orderBy('created_at')->get();
        $monthReports = $dailyReports->filter(fn (DailySalesReport $report) =>
            $report->report_date->between($monthStart->toDateString(), $monthEnd->toDateString())
        );
        $salesBaseline = $this->salesBaseline($sales, $monthStart, $monthEnd);
        foreach (self::BRANCH_COLUMNS as $code => $column) {
            unset($salesBaseline[$reportDate->toDateString().'|'.$code]);
        }
        $legacyReports = Report::query()
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get();
        foreach ($legacyReports as $legacyReport) {
            $branchCode = null;
            foreach (array_keys(self::BRANCH_COLUMNS) as $candidate) {
                if (mb_strtolower(trim((string) $legacyReport->branch)) === mb_strtolower($candidate)) {
                    $branchCode = $candidate;
                    break;
                }
            }
            if ($branchCode === null) continue;
            $devices = is_array($legacyReport->devices) ? $legacyReport->devices : [];
            $devices = array_values(array_filter(array_map(
                fn ($device) => trim((string) $device),
                $devices,
            ), fn ($device) => $device !== ''));
            $salesBaseline[$legacyReport->date->toDateString().'|'.$branchCode] = $devices ?: ['ZERO'];
        }
        $salesByDateBranch = $this->mergeSalesData(
            $salesBaseline,
            $monthReports,
            $monthStart,
            $monthEnd,
        );
        $salesByDateBranch = $this->mergeSageDeviceSales($salesByDateBranch, $dailyReports, $sageReports, $activeBranches, $monthStart, $monthEnd);
        if ($reportDate->greaterThanOrEqualTo($monthStart)) {
            foreach (CarbonPeriod::create($monthStart, min($reportDate, $monthEnd)) as $day) {
                foreach (self::BRANCH_COLUMNS as $code => $column) {
                    $key = $day->toDateString().'|'.$code;
                    if (!isset($salesByDateBranch[$key])) {
                        $salesByDateBranch[$key] = $day->isSunday() && $code !== 'VIL' ? ['SUNDAY'] : ['NIL'];
                    }
                }
            }
        }
        $gpBaseline = $this->grossProfitBaseline($gp, $monthStart, $monthEnd);
        $analysisBaseline = $rangeExport ? [] : $this->analysisBaseline($analysis);

        $this->clearRange($sales, 'A4:M'.$sales->getHighestRow());
        $this->clearRange($gp, 'A4:X34');
        $this->clearRange($analysis, 'A5:L'.$analysis->getHighestRow());
        // An uploaded starting workbook may carry older conditional formatting (e.g. SUNDAY
        // black and bold). Excel applies those first, so drop them before adding the current rules.
        foreach ([$sales, $gp, $analysis] as $sheet) $this->clearConditionalStyles($sheet);

        $this->writeSalesSheet($sales, $salesByDateBranch, $monthStart, $monthEnd);
        $this->writeGrossProfitSheet($gp, $activeBranches, $monthStart, $monthEnd, $today, $gpBaseline);
        $analysisReports = $rangeExport ? $monthReports : $dailyReports;
        $this->writeAnalysisSheet($analysis, $analysisReports, $sageReports, $activeBranches, $analysisBaseline, $monthStart, $legacyReports);
        $this->trimWorksheet($sales, 'M');
        $this->trimWorksheet($gp, 'X');
        $this->trimWorksheet($analysis, 'K');

        $workbook->getProperties()->setTitle($rangeExport ? 'Daily Sales Report '.$from.' to '.$to : 'Daily Sales Report v2');
        $workbook->getProperties()->setSubject('Automatically consolidated branch sales and Sage gross profit');
        $workbook->getProperties()->setCreator(config('dsr.company'));

        return $workbook;
    }

    public function write(Spreadsheet $workbook, $stream): void
    {
        (new Xlsx($workbook))->save($stream);
    }

    private function latestReports(): Collection
    {
        return DailySalesReport::with(['branch', 'transactions'])
            ->orderBy('report_date')->orderByDesc('created_at')->get()
            ->groupBy(fn (DailySalesReport $report) => $report->branch_id.'|'.$report->report_date->toDateString())
            ->map(fn (Collection $reports) => $reports->first())
            ->sortBy(fn (DailySalesReport $report) => $report->report_date->toDateString())
            ->values();
    }

    private function writeSalesSheet($sheet, array $salesByDateBranch, $monthStart, $monthEnd): void
    {
        // Wide enough for each branch's longest device name, so no name is wrapped or cut off.
        foreach (self::BRANCH_COLUMNS as $code => $column) {
            $longest = 0;
            foreach ($salesByDateBranch as $key => $lines) {
                if (!str_ends_with($key, '|'.$code)) continue;
                foreach ($lines as $line) $longest = max($longest, mb_strlen((string) $line));
            }
            $sheet->getColumnDimension($column)->setWidth(min(45, max(22, $longest * 1.15 + 2)));
        }
        $row = 4;
        $runningDevices = 0;
        $dayEndRows = [];

        foreach (CarbonPeriod::create($monthStart, $monthEnd) as $day) {
            $date = $day->toDateString();
            $linesByBranch = [];
            $maxLines = 1;
            foreach (self::BRANCH_COLUMNS as $code => $column) {
                $lines = $salesByDateBranch[$date.'|'.$code] ?? [];
                $linesByBranch[$code] = $lines;
                $maxLines = max($maxLines, count($lines));
            }

            $sheet->setCellValue('A'.$row, ExcelDate::PHPToExcel(DateTimeImmutable::createFromMutable($day->copy()->startOfDay())));
            for ($offset = 0; $offset < $maxLines; $offset++) {
                foreach (self::BRANCH_COLUMNS as $code => $column) {
                    if (isset($linesByBranch[$code][$offset])) {
                        $sheet->setCellValue($column.($row + $offset), $linesByBranch[$code][$offset]);
                        if ($linesByBranch[$code][$offset] !== 'ZERO' && $linesByBranch[$code][$offset] !== 'SUNDAY') $runningDevices++;
                    }
                }
            }
            $sheet->setCellValue('M'.($row + $maxLines - 1), $runningDevices);
            $dayEndRows[] = $row + $maxLines - 1;
            $row += $maxLines;
        }

        $lastRow = $row - 1;
        if ($lastRow >= 4) {
            // Separator lines left in an uploaded workbook follow its old row layout and would cut
            // through a day's device list. Remove them and draw one line under each day's last device.
            for ($dataRow = 4; $dataRow <= $lastRow; $dataRow++) {
                $borders = $sheet->getStyle('A'.$dataRow.':M'.$dataRow)->getBorders();
                $borders->getTop()->setBorderStyle(Border::BORDER_NONE);
                $borders->getBottom()->setBorderStyle(Border::BORDER_NONE);
            }
            foreach ($dayEndRows as $endRow) {
                $sheet->getStyle('A'.$endRow.':M'.$endRow)->getBorders()->getBottom()
                    ->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setARGB('FF404040');
            }
            $sheet->getStyle('B4:K'.$lastRow)->getAlignment()
                ->setWrapText(true)
                ->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle('A4:A'.$lastRow)->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
            $this->plainCentered($sheet, 'A4:M'.$lastRow);
            // Uploaded workbooks may leave a date format on the running total or "shrink to fit"
            // on device cells (making some names smaller); reset both.
            $sheet->getStyle('M4:M'.$lastRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
            $sheet->getStyle('B4:K'.$lastRow)->getAlignment()->setShrinkToFit(false);
            for ($dataRow = 4; $dataRow <= $lastRow; $dataRow++) {
                $sheet->getRowDimension($dataRow)->setRowHeight(-1);
            }

            $range = 'B4:K'.$lastRow;
            $sheet->getStyle('B4:M'.$lastRow)->getFont()->getColor()->setARGB('FF202124');
            $this->colorMarkers($sheet, $range);
            $sheet->setConditionalStyles($range, [
                $this->textHighlight('B4', 'NIL', self::NIL_COLOR),
                $this->textHighlight('B4', 'SUNDAY', self::SUNDAY_COLOR),
            ]);
        }
    }

    private function writeGrossProfitSheet($sheet, Collection $branches, $monthStart, $monthEnd, $today, array $gpBaseline): void
    {
        foreach (self::GP_COLUMNS as $code => $column) {
            $sheet->setCellValue($column.'2', (float) ($branches->get($code)?->daily_target ?? config('dsr.branches.'.$code, 0)));
        }
        $branchAliases = [];
        foreach ($branches as $branch) {
            foreach ($branch->normalizedLabels() as $alias) {
                $branchAliases[$alias] = $branch->code;
            }
        }

        $profits = $gpBaseline;
        $reportDate = $today->copy()->subDay();
        foreach (self::GP_COLUMNS as $code => $column) {
            unset($profits[$reportDate->toDateString().'|'.$code]);
        }
        Report::query()->whereBetween('date', [$monthStart->toDateString(), $reportDate->toDateString()])
            ->get()->each(function (Report $report) use (&$profits): void {
                $profits[$report->date->toDateString().'|'.$report->branch] = (float) $report->gp;
            });
        SageSalesReport::query()->whereDate('date_from', '>=', $monthStart->toDateString())
            ->whereDate('date_to', '<=', $monthEnd->toDateString())->with('items')->orderBy('created_at')->get()
            ->each(function (SageSalesReport $report) use (&$profits, $branchAliases) {
                if (!$report->date_from || !$report->date_to || !$report->date_from->equalTo($report->date_to)) return;
                $branchCode = $branchAliases[Branch::normalizeLabel($report->project_code)] ?? null;
                if (!$branchCode) return;
                $profits[$report->date_from->toDateString().'|'.$branchCode] = (float) $report->total_profit;
            });

        $row = 4;
        foreach (CarbonPeriod::create($monthStart, $monthEnd) as $day) {
            $date = $day->toDateString();
            $sheet->setCellValue('A'.$row, ExcelDate::PHPToExcel(DateTimeImmutable::createFromMutable($day->copy()->startOfDay())));
            foreach (self::GP_COLUMNS as $code => $column) {
                if (isset($profits[$date.'|'.$code])) $sheet->setCellValue($column.$row, $profits[$date.'|'.$code]);
                elseif ($day->isSunday() && $code !== 'VIL') {
                    $sheet->setCellValue($column.$row, 'SUNDAY');
                }
                elseif ($day->lessThanOrEqualTo($reportDate)) $sheet->setCellValue($column.$row, 'NIL');
            }
            $sheet->setCellValue('W'.$row, '=IF(COUNT(C'.$row.':U'.$row.')=0,"",SUM(C'.$row.':U'.$row.'))');
            $sheet->setCellValue('X'.$row, '=IF(A'.$row.'>TODAY(),"",AVERAGE($W$4:W'.$row.'))');
            $sheet->getStyle('W'.$row)->getFont()->getColor()->setARGB('FF000000');
            $row++;
        }

        $lastDayRow = $row - 1;
        $this->plainCentered($sheet, 'A4:X'.$lastDayRow);
        $summaryRow = max(35, $lastDayRow + 1);
        foreach (self::GP_COLUMNS as $code => $column) {
            $target = (float) ($branches->get($code)?->daily_target ?? config('dsr.branches.'.$code, 0));
            $operatingDays = 0;
            $profitToDate = 0.0;
            foreach (CarbonPeriod::create($monthStart, min($today, $monthEnd)) as $day) {
                if ($code === 'VIL' || !$day->isSunday()) $operatingDays++;
                $amount = $profits[$day->toDateString().'|'.$code] ?? null;
                if (is_numeric($amount)) $profitToDate += (float) $amount;
            }
            $achievement = $target > 0 && $operatingDays > 0 ? $profitToDate / ($target * $operatingDays) : 0;
            $sheet->setCellValue($column.$summaryRow, $achievement);
            $sheet->getStyle($column.$summaryRow)->getNumberFormat()->setFormatCode('0%');
        }

        foreach (self::GP_COLUMNS as $column) {
            $range = $column.'4:'.$column.$lastDayRow;
            $sheet->getStyle($range)->getFont()->getColor()->setARGB('FF202124');

            // Profit is green when it meets the branch's daily target (row 2), red when below.
            $metTarget = new Conditional();
            $metTarget->setConditionType(Conditional::CONDITION_EXPRESSION);
            $metTarget->addCondition('AND(ISNUMBER('.$column.'4),'.$column.'4>='.$column.'$2)');
            $metTarget->getStyle()->getFont()->setBold(false)->getColor()->setARGB('FF008000');

            $belowTarget = new Conditional();
            $belowTarget->setConditionType(Conditional::CONDITION_EXPRESSION);
            $belowTarget->addCondition('AND(ISNUMBER('.$column.'4),'.$column.'4<'.$column.'$2)');
            $belowTarget->getStyle()->getFont()->setBold(false)->getColor()->setARGB('FFFF0000');
            $this->colorMarkers($sheet, $range);

            $sheet->setConditionalStyles($range, [
                $metTarget,
                $belowTarget,
                $this->textHighlight($column.'4', 'NIL', self::NIL_COLOR),
                $this->textHighlight($column.'4', 'SUNDAY', self::SUNDAY_COLOR),
            ]);
        }

        $totalHighlight = new Conditional();
        $totalHighlight->setConditionType(Conditional::CONDITION_EXPRESSION);
        $sheet->getStyle('W4:W'.$lastDayRow)->getFont()->getColor()->setARGB('FF202124');
        $totalHighlight->addCondition('AND(ISNUMBER(W4),W4>=W$2)');
        $totalHighlight->getStyle()->getFont()->getColor()->setARGB('FF008000');
        $sheet->setConditionalStyles('W4:W'.$lastDayRow, [$totalHighlight]);
    }

    private function writeAnalysisSheet($sheet, Collection $reports, Collection $sageReports, Collection $branches, array $baseline, $monthStart, Collection $legacyReports): void
    {
        $sheet->setCellValue('E1', 'CHS');
        $monthly = $baseline;
        $currentMonth = $monthStart->format('Y-m');
        // The DSR Analysis sheet is a device count. Do not derive it from the
        // Sales sheet, which may contain baseline rows or non-device products.
        // Keep a branch blank until a daily return arrives so missing reports
        // are not presented as confirmed zero-device days.
        unset($monthly[$currentMonth]);
        foreach ($reports as $report) {
            $month = $report->report_date->format('Y-m');
            $code = $report->branch->code;
            $count = $report->transactions->where('category', 'device')->sum(fn ($transaction) => max(1, (int) round((float) ($transaction->quantity ?? 1))));
            if ($month === $currentMonth && $code !== 'eCOM') {
                $monthly[$currentMonth][$code] ??= 0;
                $monthly[$currentMonth][$code] += $count;
            }
            elseif (!isset($baseline[$month][$code])) {
                $monthly[$month][$code] ??= 0;
                $monthly[$month][$code] += $count;
            }
        }
        $dailyKeys = $reports->mapWithKeys(fn (DailySalesReport $report) => [$report->report_date->toDateString().'|'.$report->branch->code => true]);
        foreach ($legacyReports as $legacyReport) {
            $branchCode = null;
            foreach (array_keys(self::BRANCH_COLUMNS) as $candidate) {
                if (mb_strtolower(trim((string) $legacyReport->branch)) === mb_strtolower($candidate)) {
                    $branchCode = $candidate;
                    break;
                }
            }
            if ($branchCode === null || $branchCode === 'eCOM') continue;
            $date = $legacyReport->date->toDateString();
            $key = $date.'|'.$branchCode;
            if ($dailyKeys->has($key)) continue;
            $month = substr($date, 0, 7);
            $devices = is_array($legacyReport->devices) ? $legacyReport->devices : [];
            $monthly[$month][$branchCode] ??= 0;
            $monthly[$month][$branchCode] += count(array_filter($devices, fn ($device) => trim((string) $device) !== ''));
            $dailyKeys->put($key, true);
        }
        $sageByDateBranch = [];
        foreach ($sageReports as $report) {
            if (!$report->date_from || !$report->date_to || !$report->date_from->equalTo($report->date_to)) continue;
            $date = $report->date_from->toDateString();
            $branch = $this->branchForProject($branches, $report->project_code);
            if (!$branch || $branch->code === 'eCOM') continue;
            $key = $date.'|'.$branch->code;
            if (!$dailyKeys->has($key)) $sageByDateBranch[$key][] = $report;
        }
        foreach ($sageByDateBranch as $key => $reportsForDay) {
            [$date, $code] = explode('|', $key, 2);
            $month = substr($date, 0, 7);
            $monthly[$month][$code] ??= 0;
            foreach ($reportsForDay as $report) {
                foreach ($report->items as $item) {
                    if ($this->isSageDeviceItem($item->item_code, $item->item_description)) {
                        $monthly[$month][$code] += max(1, (int) round((float) ($item->quantity_sold ?? 1)));
                    }
                }
            }
        }
        ksort($monthly);

        $row = 5;
        foreach ($monthly as $month => $counts) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $month.'-01');
            $sheet->setCellValue('A'.$row, ExcelDate::PHPToExcel($date));
            foreach (array_slice(self::BRANCH_COLUMNS, 0, 9, true) as $code => $column) {
                if ($branches->has($code) && array_key_exists($code, $counts)) $sheet->setCellValue($column.$row, $counts[$code]);
            }
            $sheet->setCellValue('K'.$row, '=SUM(B'.$row.':J'.$row.')');
            $row++;
        }
        if ($row > 5) $this->plainCentered($sheet, 'A5:K'.($row - 1));
    }

    private function clearConditionalStyles($sheet): void
    {
        foreach (array_keys($sheet->getConditionalStylesCollection()) as $range) {
            $sheet->removeConditionalStyles($range);
        }
    }

    /** Data cells are centred, Calibri 12 and never bold, whatever style the template left on them. */
    private function plainCentered($sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(false)->setItalic(false)->setName('Calibri')->setSize(12);
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /** Colour NIL red and SUNDAY blue directly too, for viewers that ignore conditional formatting. */
    private function colorMarkers($sheet, string $range): void
    {
        foreach ($sheet->rangeToArray($range, null, false, false, true) as $row => $cells) {
            foreach ($cells as $column => $value) {
                $color = match ($value) { 'NIL' => self::NIL_COLOR, 'SUNDAY' => self::SUNDAY_COLOR, default => null };
                if ($color) $sheet->getStyle($column.$row)->getFont()->getColor()->setARGB($color);
            }
        }
    }

    private function textHighlight(string $firstCell, string $text, string $color): Conditional
    {
        $conditional = new Conditional();
        $conditional->setConditionType(Conditional::CONDITION_EXPRESSION);
        $conditional->addCondition($firstCell.'="'.$text.'"');
        $conditional->getStyle()->getFont()->setBold(false)->getColor()->setARGB($color);
        return $conditional;
    }

    private function clearRange($sheet, string $range): void
    {
        foreach ($sheet->rangeToArray($range, null, false, false, true) as $row => $cells) {
            foreach (array_keys($cells) as $column) $sheet->setCellValue($column.$row, null);
        }
    }

    private function trimWorksheet($sheet, string $lastDataColumn): void
    {
        $lastDataRow = max(1, $sheet->getHighestDataRow());
        $highestRow = $sheet->getHighestRow();
        if ($highestRow > $lastDataRow) {
            $sheet->removeRow($lastDataRow + 1, $highestRow - $lastDataRow);
        }

        $lastDataColumnIndex = Coordinate::columnIndexFromString($lastDataColumn);
        $highestColumnIndex = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        if ($highestColumnIndex > $lastDataColumnIndex) {
            $sheet->removeColumnByIndex($lastDataColumnIndex + 1, $highestColumnIndex - $lastDataColumnIndex);
        }

        $sheet->getPageSetup()->setPrintArea('A1:'.$lastDataColumn.$lastDataRow);
        $sheet->setSelectedCell('A1');
    }

    private function salesBaseline($sheet, $monthStart, $monthEnd): array
    {
        $baseline = [];
        $date = null;
        for ($row = 4; $row <= $sheet->getHighestRow(); $row++) {
            $value = $sheet->getCell('A'.$row)->getValue();
            if (is_numeric($value) && (float) $value > 10000) {
                $date = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }
            if (!$date || $date < $monthStart->toDateString() || $date > $monthEnd->toDateString()) continue;
            foreach (self::BRANCH_COLUMNS as $code => $column) {
                $item = (string) $this->plainValue($sheet->getCell($column.$row)->getValue());
                if ($item !== '') $baseline[$date.'|'.$code][] = $item;
            }
        }
        return $baseline;
    }

    private function mergeSalesData(array $baseline, Collection $reports, $monthStart, $monthEnd): array
    {
        $merged = $baseline;
        $reportsByDateBranch = $reports->keyBy(fn (DailySalesReport $report) => $report->report_date->toDateString().'|'.$report->branch->code);
        foreach ($reportsByDateBranch as $key => $report) {
            $lines = [];
            foreach ($report->transactions->where('category', 'device') as $transaction) {
                $quantity = max(1, (int) round((float) ($transaction->quantity ?? 1)));
                for ($i = 0; $i < $quantity; $i++) $lines[] = trim((string) $transaction->item_name) ?: 'UNSPECIFIED DEVICE';
            }
            $merged[$key] = $lines ?: ['ZERO'];
        }
        foreach (CarbonPeriod::create($monthStart, $monthEnd) as $day) {
            if (!$day->isSunday()) continue;
            foreach (self::BRANCH_COLUMNS as $code => $column) {
                if ($code === 'VIL') continue;
                $key = $day->toDateString().'|'.$code;
                if (!isset($merged[$key])) $merged[$key] = ['SUNDAY'];
            }
        }
        return $merged;
    }

    private function mergeSageDeviceSales(array $sales, Collection $dailyReports, Collection $sageReports, Collection $branches, $monthStart, $monthEnd): array
    {
        $dailyKeys = $dailyReports->mapWithKeys(fn (DailySalesReport $report) => [$report->report_date->toDateString().'|'.$report->branch->code => true]);
        $sageKeys = [];
        foreach ($sageReports as $report) {
            if (!$report->date_from || !$report->date_to || !$report->date_from->equalTo($report->date_to)) continue;
            $date = $report->date_from->toDateString();
            if ($date < $monthStart->toDateString() || $date > $monthEnd->toDateString()) continue;
            $branch = $this->branchForProject($branches, $report->project_code);
            if (!$branch) continue;
            $key = $date.'|'.$branch->code;
            if ($dailyKeys->has($key)) continue;

            $devices = [];
            foreach ($report->items as $item) {
                if (!$this->isSageDeviceItem($item->item_code, $item->item_description)) continue;
                $quantity = max(1, (int) round((float) ($item->quantity_sold ?? 1)));
                for ($i = 0; $i < $quantity; $i++) $devices[] = trim((string) $item->item_description);
            }
            if ($devices) {
                $sales[$key] = isset($sageKeys[$key])
                    ? array_merge($sales[$key] ?? [], $devices)
                    : $devices;
                $sageKeys[$key] = true;
            }
        }
        return $sales;
    }

    private function branchForProject(Collection $branches, ?string $project): ?Branch
    {
        return Branch::resolveLabel($branches, $project);
    }

    private function isSageDeviceItem(?string $code, ?string $description): bool
    {
        $label = mb_strtolower(trim((string) $code.' '.(string) $description));
        if ($label === '' || preg_match('/\b(item code|item description|service|simex|airtime|line|accessor|back\s*cover|cover|screen|protector|glass|charger|cable|battery|earphone|headset|case|adapter|repair|lcd|display)\b/i', $label)) return false;
        return (bool) preg_match('/\b(phone|mobile|smartphone|handset|smarta|samhe|bontel|samsung|galaxy|redmi|xiaomi|oppo|vivo|tecno|infinix|itel|nokia|iphone|honor|huawei|realme|motorola|pixel)\b/i', $label);
    }

    private function grossProfitBaseline($sheet, $monthStart, $monthEnd): array
    {
        $baseline = [];
        for ($row = 4; $row <= min(34, $sheet->getHighestRow()); $row++) {
            $value = $sheet->getCell('A'.$row)->getValue();
            if (!is_numeric($value) || (float) $value <= 10000) continue;
            $date = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            if ($date < $monthStart->toDateString() || $date > $monthEnd->toDateString()) continue;
            foreach (self::GP_COLUMNS as $code => $column) {
                $profit = $this->plainValue($sheet->getCell($column.$row)->getValue());
                if ($profit !== null && $profit !== '') $baseline[$date.'|'.$code] = $profit;
            }
        }
        return $baseline;
    }

    /**
     * Uploaded workbooks may hold formatted (rich) text such as a black, bold "SUNDAY". Copying
     * that formatting would override the workbook's colours, so keep only the plain value, with
     * the NIL / SUNDAY markers in their standard spelling.
     */
    private function plainValue($value)
    {
        if ($value instanceof RichText) $value = $value->getPlainText();
        if (!is_string($value)) return $value;
        $value = trim($value);
        $marker = mb_strtoupper($value);
        return in_array($marker, ['NIL', 'SUNDAY', 'ZERO'], true) ? $marker : $value;
    }

    private function analysisBaseline($sheet): array
    {
        $baseline = [];
        $columns = array_slice(self::BRANCH_COLUMNS, 0, 9, true);
        for ($row = 5; $row <= $sheet->getHighestRow(); $row++) {
            $value = $sheet->getCell('A'.$row)->getValue();
            if (!is_numeric($value) || (float) $value <= 10000) continue;
            $month = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m');
            foreach ($columns as $code => $column) {
                $count = $sheet->getCell($column.$row)->getValue();
                if (is_numeric($count)) $baseline[$month][$code] = (int) $count;
            }
        }
        return $baseline;
    }
}
