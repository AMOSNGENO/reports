<?php

namespace App\Services\Reports\Parsing;

use App\Models\Branch;
use App\Services\Reports\ReportParseException;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class DailySalesReturnParser
{
    public function parse(string $path): array
    {
        $workbook = IOFactory::load($path);
        $branches = Branch::where('active', true)->get();
        $records = [];

        foreach ($workbook->getAllSheets() as $sheet) {
            if (!$this->contains($sheet, 'DAILY SALES RETURN')) continue;

            $branchName = trim((string) $sheet->getCell('F7')->getValue());
            $hasEnteredData = $this->hasEnteredData($sheet);
            if ($branchName === '' && !$hasEnteredData) continue; // Blank date tabs are unused template worksheets.

            $branch = $branches->first(function (Branch $item) use ($branchName) {
                $names = array_merge([$item->code, $item->name], $item->aliases ?? [], config('dsr.branch_aliases.'.$item->code, []));
                return collect($names)->contains(fn ($name) => mb_strtolower(trim((string) $name)) === mb_strtolower(trim($branchName)));
            });
            if (!$branch) throw new ReportParseException("Unknown business unit '{$branchName}' on worksheet '{$sheet->getTitle()}'.");

            $date = $this->reportDate($sheet);
            if (!$date && !$hasEnteredData) continue; // Unused template worksheet.
            if (!$date) throw new ReportParseException("Report date is missing or unreadable on worksheet '{$sheet->getTitle()}'.");

            $deviceBlock = $this->section($sheet, '1. DEVICE SALES', '2. SERVICE (OUT OF WARRANTY)');
            $serviceBlock = $this->section($sheet, '2. SERVICE (OUT OF WARRANTY)', '3. SERVICE (IN WARRANTY)');
            $inWarrantyBlock = $this->section($sheet, '3. SERVICE (IN WARRANTY)', '4. ACCESSORIES SALE');
            $accessoryBlock = $this->section($sheet, '4. ACCESSORIES SALE', 'BANKINGS');

            $transactions = array_merge(
                $this->deviceLines($sheet, $deviceBlock),
                $this->serviceLines($sheet, $serviceBlock, 'service_out'),
                $this->serviceLines($sheet, $inWarrantyBlock, 'service_in'),
                $this->accessoryLines($sheet, $accessoryBlock),
            );

            $fields = $this->summaryFields($sheet);
            $totals = [
                'device_sales_total' => $deviceBlock ? $this->amountAt($sheet, $deviceBlock['total_row'], 'I') : null,
                'out_of_warranty_total' => $serviceBlock ? $this->amountAt($sheet, $serviceBlock['total_row'], 'I') : null,
                'in_warranty_total' => $inWarrantyBlock ? $this->amountAt($sheet, $inWarrantyBlock['total_row'], 'I') : null,
                'accessories_total' => $accessoryBlock ? $this->amountAt($sheet, $accessoryBlock['total_row'], 'I') : null,
                'airtime_total' => $fields['airtime'] ?? null,
                'lines_total' => $fields['lines'] ?? null,
                'simex_total' => $fields['simex'] ?? null,
                'mpesa_total' => $fields['mpesa'] ?? null,
                'grand_total_sales' => $fields['grand_total_sales'] ?? null,
                'deposit_utilised' => $fields['deposit_utilised'] ?? null,
                'paybill' => $fields['paybill'] ?? null,
                'bank_deposits' => $fields['bank_deposits'] ?? null,
                'cash' => $fields['cash'] ?? null,
                'total_banking' => $fields['total_banking'] ?? null,
                'variance' => $fields['variance'] ?? null,
            ];

            $reconciliation = null;
            if ($totals['grand_total_sales'] !== null && $totals['total_banking'] !== null && $totals['variance'] !== null) {
                $reconciliation = abs(abs($totals['grand_total_sales'] - $totals['total_banking']) - abs($totals['variance']));
            }
            $lineCheck = $this->lineTotalDifference($transactions, $totals);
            $warnings = [];
            if ($reconciliation !== null && $reconciliation > 0.01) $warnings[] = 'Banking variance does not reconcile with sales and banking totals.';
            if ($lineCheck > 0.01) $warnings[] = 'One or more section totals differ from the listed line values.';
            if ($totals['grand_total_sales'] === null) $warnings[] = 'Grand total sales is blank.';
            if ($totals['total_banking'] === null) $warnings[] = 'Total banking is blank.';

            $notes = $this->notes($sheet);
            $records[] = [
                'branch' => $branch,
                'report_date' => $date,
                'business_unit_leader' => trim((string) $sheet->getCell('F6')->getValue()) ?: null,
                'totals' => $totals,
                'reconciliation_difference' => $reconciliation,
                'validation_status' => $warnings ? 'review' : 'valid',
                'warnings' => $warnings,
                'transactions' => $transactions,
                'notes' => $notes,
                'raw_fields' => [
                    'source_worksheet' => $sheet->getTitle(),
                    'source_cells' => ['business_unit_leader' => 'F6', 'business_unit_name' => 'F7', 'report_date' => 'F8'],
                    'source_date_value' => $sheet->getCell('F8')->getValue(),
                    'formula_values' => $this->formulaTotals($sheet),
                ],
            ];
        }

        if (!$records) throw new ReportParseException('No Daily Sales Return worksheets were found.');
        $seen = [];
        foreach ($records as $record) {
            $key = $record['branch']->id.'|'.$record['report_date'];
            if (isset($seen[$key])) throw new ReportParseException('The workbook contains more than one worksheet for '.$record['branch']->name.' on '.$record['report_date'].'.');
            $seen[$key] = true;
        }

        return $records;
    }

    private function reportDate($sheet): ?string
    {
        $title = trim($sheet->getTitle());
        if (preg_match('/^(\d{1,2})[-.](\d{1,2})[-.](\d{4})$/', $title, $match)) {
            return DateTimeImmutable::createFromFormat('!j-n-Y', $match[1].'-'.$match[2].'-'.$match[3])?->format('Y-m-d');
        }

        $value = $sheet->getCell('F8')->getValue();
        if (is_numeric($value) && (float) $value > 10000) {
            try { return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d'); } catch (Throwable) { return null; }
        }
        if (is_string($value) && trim($value) !== '') {
            try { return (new DateTimeImmutable(trim($value)))->format('Y-m-d'); } catch (Throwable) { }
        }
        return null;
    }

    private function contains($sheet, string $needle): bool
    {
        $maxRow = min($sheet->getHighestRow(), 14);
        for ($row = 1; $row <= $maxRow; $row++) {
            foreach (range('A', 'J') as $column) {
                if (str_contains(mb_strtoupper((string) $sheet->getCell($column.$row)->getValue()), mb_strtoupper($needle))) return true;
            }
        }
        return false;
    }

    private function section($sheet, string $startLabel, string $endLabel): ?array
    {
        $start = null;
        $end = null;
        for ($row = 1; $row <= min($sheet->getHighestRow(), 100); $row++) {
            $text = mb_strtoupper(implode(' ', array_map(fn ($column) => (string) $sheet->getCell($column.$row)->getValue(), range('A', 'J'))));
            if ($start === null && str_contains($text, $startLabel)) $start = $row;
            elseif ($start !== null && str_contains($text, $endLabel)) { $end = $row; break; }
        }
        if ($start === null || $end === null) return null;
        $totalRow = null;
        for ($row = $start + 1; $row < $end; $row++) {
            if (mb_strtoupper(trim((string) $sheet->getCell('H'.$row)->getValue())) === 'TOTAL') { $totalRow = $row; break; }
        }
        if (!$totalRow) $totalRow = $end - 1;
        return ['start_row' => $start + 1, 'end_row' => $totalRow - 1, 'total_row' => $totalRow];
    }

    private function deviceLines($sheet, ?array $block): array
    {
        if (!$block) return [];
        $lines = [];
        for ($row = $block['start_row']; $row <= $block['end_row']; $row++) {
            $name = trim((string) $sheet->getCell('C'.$row)->getValue());
            $serial = trim((string) $sheet->getCell('E'.$row)->getValue());
            $amount = $this->amountAt($sheet, $row, 'I');
            if (mb_strtoupper($name) === 'DEVICE MODEL' || ($name === '' && $serial === '' && $amount === null)) continue;
            $lines[] = ['category' => 'device', 'item_name' => $name ?: null, 'serial_number' => $serial ?: null, 'amount' => $amount, 'quantity' => 1, 'raw_fields' => ['worksheet_row' => $row]];
        }
        return $lines;
    }

    private function serviceLines($sheet, ?array $block, string $category): array
    {
        if (!$block) return [];
        $lines = [];
        for ($row = $block['start_row']; $row <= $block['end_row']; $row++) {
            $item = trim((string) $sheet->getCell('C'.$row)->getValue());
            $identifier = trim((string) $sheet->getCell('D'.$row)->getValue());
            $jobCard = trim((string) $sheet->getCell('E'.$row)->getValue());
            $description = trim((string) $sheet->getCell('F'.$row)->getValue());
            $amount = $this->amountAt($sheet, $row, 'I');
            if (mb_strtoupper($item) === 'DEVICE MODEL' || (!$item && !$identifier && !$jobCard && !$description && $amount === null)) continue;
            $lines[] = ['category' => $category, 'item_name' => $item ?: null, 'serial_number' => $identifier ?: null, 'job_card_number' => $jobCard ?: null, 'description' => $description ?: null, 'amount' => $amount, 'quantity' => null, 'raw_fields' => ['worksheet_row' => $row]];
        }
        return $lines;
    }

    private function accessoryLines($sheet, ?array $block): array
    {
        if (!$block) return [];
        $lines = [];
        for ($row = $block['start_row']; $row <= $block['end_row']; $row++) {
            $item = trim((string) $sheet->getCell('C'.$row)->getValue());
            $amount = $this->amountAt($sheet, $row, 'I');
            if (mb_strtoupper($item) === 'TYPE' || (!$item && $amount === null)) continue;
            $lines[] = ['category' => 'accessory', 'item_name' => $item ?: null, 'amount' => $amount, 'quantity' => null, 'raw_fields' => ['worksheet_row' => $row]];
        }
        return $lines;
    }

    private function summaryFields($sheet): array
    {
        $fields = [];
        for ($row = 1; $row <= min($sheet->getHighestRow(), 100); $row++) {
            $label = mb_strtoupper(trim(implode(' ', array_map(fn ($column) => (string) $sheet->getCell($column.$row)->getValue(), ['F','G','H']))));
            $key = match (true) {
                str_contains($label, 'GRAND TOTAL SALES') => 'grand_total_sales',
                str_contains($label, 'AIRTIME') => 'airtime',
                preg_match('/\bLINES\b/', $label) === 1 => 'lines',
                str_contains($label, 'SIMEX') => 'simex',
                str_contains($label, 'MPESA') || str_contains($label, 'M-PESA') => 'mpesa',
                str_contains($label, 'DEPOSIT UTILISED') || preg_match('/\bPDG\b/', $label) === 1 => 'deposit_utilised',
                str_contains($label, 'PAYBILL') => 'paybill',
                preg_match('/\bBANK\b/', $label) === 1 => 'bank_deposits',
                preg_match('/\bCASH\b/', $label) === 1 => 'cash',
                str_contains($label, 'VARIANCE') => 'variance',
                default => null,
            };
            if ($key) $fields[$key] = $this->amountAt($sheet, $row, 'I');
            if (str_contains($label, 'BANKINGS')) {
                for ($bankRow = $row + 1; $bankRow <= min($sheet->getHighestRow(), $row + 12); $bankRow++) {
                    if (mb_strtoupper(trim((string) $sheet->getCell('H'.$bankRow)->getValue())) === 'TOTAL') {
                        $fields['total_banking'] = $this->amountAt($sheet, $bankRow, 'I');
                        break;
                    }
                }
            }
        }
        return $fields;
    }

    private function notes($sheet): ?string
    {
        for ($row = 1; $row <= min($sheet->getHighestRow(), 100); $row++) {
            if (str_contains(mb_strtoupper((string) $sheet->getCell('C'.$row)->getValue()), 'NOTES EXPLAINING VARIANCES')) {
                $notes = [];
                for ($n = $row + 1; $n <= min($sheet->getHighestRow(), $row + 20); $n++) {
                    $text = trim((string) $sheet->getCell('C'.$n)->getValue());
                    if (str_contains(mb_strtoupper($text), 'SENT BY EMAIL')) break;
                    if ($text !== '') $notes[] = $text;
                }
                return $notes ? implode("\n", $notes) : null;
            }
        }
        return null;
    }

    private function amountAt($sheet, int $row, string $column): ?float
    {
        $cell = $sheet->getCell($column.$row);
        $value = $cell->getValue();
        if ($value === null || $value === '') return null;
        if (is_string($value) && str_starts_with($value, '=')) {
            try { $value = $cell->getCalculatedValue(); } catch (Throwable) { $value = $cell->getOldCalculatedValue(); }
        }
        if (!is_numeric($value)) return null;
        return round((float) $value, 2);
    }

    private function hasEnteredData($sheet): bool
    {
        $headerValues = ['TOTAL', 'AMOUNT', 'TYPE', 'DEVICE MODEL', 'IMEI NO', 'IMEI/SERIAL NO', 'IMEI / SERIAL NO', 'WORK DONE', 'JOB CARD NO', 'ITEM DESCRIPTION', 'ACCESSORIES', 'BANKINGS', 'AIRTIME', 'LINES', 'SIMEX', 'MPESA', 'M-PESA', 'GRAND TOTAL SALES', 'BANK', 'CASH', 'VARIANCE', 'DEPOSIT UTILISED', 'PAYBILL'];
        foreach ([[12, 20], [25, 34], [36, 48]] as [$from, $to]) {
            for ($row = $from; $row <= min($to, $sheet->getHighestRow()); $row++) {
                foreach (['C', 'D', 'E', 'F', 'I'] as $column) {
                    $value = $sheet->getCell($column.$row)->getValue();
                    if ($value === null || $value === '' || (is_string($value) && str_starts_with($value, '='))) continue;
                    if (is_numeric($value) && (float) $value === 0.0) continue;
                    if (in_array(mb_strtoupper(trim((string) $value)), [...$headerValues, 'N/A', 'NA', '-'], true)) continue;
                    if (preg_match('/^\d+\s*\.\s*(DEVICE SALES|SERVICE|ACCESSORIES)/i', trim((string) $value))) continue;
                    return true;
                }
            }
        }
        return false;
    }

    private function lineTotalDifference(array $lines, array $totals): float
    {
        $groups = ['device' => 'device_sales_total', 'service_out' => 'out_of_warranty_total', 'service_in' => 'in_warranty_total', 'accessory' => 'accessories_total'];
        $maxDifference = 0.0;
        foreach ($groups as $category => $field) {
            if ($totals[$field] === null) continue;
            $sum = collect($lines)->where('category', $category)->sum(fn ($line) => $line['amount'] ?? 0);
            $maxDifference = max($maxDifference, abs($sum - $totals[$field]));
        }
        return $maxDifference;
    }

    private function formulaTotals($sheet): array
    {
        $values = [];
        for ($row = 1; $row <= min($sheet->getHighestRow(), 100); $row++) {
            $label = trim(implode(' ', array_map(fn ($column) => (string) $sheet->getCell($column.$row)->getValue(), ['F','G','H'])));
            $formula = $sheet->getCell('I'.$row)->getValue();
            if ($label && is_string($formula) && str_starts_with($formula, '=')) {
                try { $values[$label] = $sheet->getCell('I'.$row)->getCalculatedValue(); } catch (Throwable) { $values[$label] = $sheet->getCell('I'.$row)->getOldCalculatedValue(); }
            }
        }
        return $values;
    }
}
