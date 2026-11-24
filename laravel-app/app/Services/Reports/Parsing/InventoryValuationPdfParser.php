<?php

namespace App\Services\Reports\Parsing;

use App\Services\Reports\ReportParseException;
use DateTimeImmutable;
use Smalot\PdfParser\Parser;

class InventoryValuationPdfParser
{
    public function parse(string $path, ?string $filename = null): array
    {
        $document = (new Parser())->parseFile($path);
        $text = $document->getText();
        if (!preg_match('/Inventory\s+Valuation/i', $text)) throw new ReportParseException('PDF is not an Inventory Valuation report.');

        $timestamp = null;
        if (preg_match('/(\d{1,2}-[A-Za-z]{3}-\d{2})\s+(\d{2}:\d{2}:\d{2})/', $text, $match)) {
            $date = DateTimeImmutable::createFromFormat('!d-M-y H:i:s', $match[1].' '.$match[2]);
            $timestamp = $date?->format('Y-m-d H:i:s');
        }
        if (!$timestamp && $filename && preg_match('/(?<!\d)(\d{8})_(\d{6})(?!\d)/', $filename, $match)) {
            $date = DateTimeImmutable::createFromFormat('!Ymd His', $match[1].' '.$match[2]);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $timestamp = $date->format('Y-m-d H:i:s');
            }
        }
        if (!$timestamp) throw new ReportParseException('The Inventory Valuation snapshot timestamp was not found.');

        $items = [];
        $warnings = [];
        foreach (PdfTextRows::fromDocument($document) as $row) {
            $cells = $row['cells'];
            $code = null;
            $description = null;
            $warehouse = null;
            $group = null;
            $numbers = [];
            foreach ($cells as $cell) {
                $x = $cell['x']; $value = $cell['text'];
                if ($x < 80 && $code === null && !in_array(mb_strtolower($value), ['pack', 'totals', 'total'], true)) $code = $value;
                elseif ($x >= 80 && $x < 290 && $description === null) $description = $value;
                elseif ($x >= 285 && $x < 345 && $warehouse === null) $warehouse = $value;
                elseif ($x >= 345 && $x < 410 && $group === null) $group = $value;
                else {
                    $number = PdfTextRows::number($value);
                    if ($number !== null) $numbers[] = ['x' => $x, 'value' => $number];
                }
            }
            if (!$code || !$description || in_array(mb_strtolower(trim($code)), ['pack', 'item code', 'warehouse', 'totals', 'total'], true)) continue;
            if (mb_strtolower(trim($description)) === 'item description') continue;

            $unitCost = null; $quantity = null; $value = null;
            foreach ($numbers as $number) {
                if ($number['x'] >= 405 && $number['x'] < 460 && $unitCost === null) $unitCost = $number['value'];
                elseif ($number['x'] >= 460 && $number['x'] < 535 && $quantity === null) $quantity = $number['value'];
                elseif ($number['x'] >= 535 && $value === null) $value = $number['value'];
            }
            if ($unitCost === null || $quantity === null || $value === null) {
                $warnings[] = "Inventory line {$code} is missing one or more valuation figures.";
            }
            $warehouse = $warehouse ?: $this->previousWarehouse($items);
            $group = $group ?: $this->previousGroup($items);
            $items[] = [
                'item_code' => $code, 'item_description' => $description, 'warehouse' => $warehouse,
                'product_group' => $group, 'unit_cost' => $unitCost, 'quantity_on_hand' => $quantity,
                'inventory_value' => $value,
            ];
        }
        if (!$items) throw new ReportParseException('No inventory item rows could be extracted from this PDF.');

        $sum = round(array_sum(array_column($items, 'inventory_value')), 2);
        $statedTotal = null;
        if (preg_match('/Totals\s+([\d,]+\.\d{2})/i', $text, $match)) $statedTotal = PdfTextRows::number($match[1]);
        if ($statedTotal === null) {
            foreach (array_reverse(PdfTextRows::fromDocument($document)) as $row) {
                foreach ($row['cells'] as $cell) {
                    if (($number = PdfTextRows::number($cell['text'])) !== null) { $statedTotal = $number; break 2; }
                }
            }
        }
        if ($statedTotal === null) throw new ReportParseException('The Inventory Valuation report total was not found.');
        $difference = round($sum - $statedTotal, 2);
        if (abs($difference) > 0.01) $warnings[] = 'The sum of item valuation values does not match the stated report total.';

        return [
            'report_date' => substr($timestamp, 0, 10), 'snapshot_at' => $timestamp,
            'total_inventory_value' => $statedTotal, 'item_value_sum' => $sum,
            'reconciliation_difference' => $difference, 'validation_status' => $warnings ? 'review' : 'valid',
            'warnings' => array_values(array_unique($warnings)), 'items' => $items,
            'raw_fields' => ['page_count' => count($document->getPages()), 'snapshot_type' => 'inventory_valuation'],
        ];
    }

    private function previousWarehouse(array $items): ?string { return $items ? end($items)['warehouse'] : null; }
    private function previousGroup(array $items): ?string { return $items ? end($items)['product_group'] : null; }
}
