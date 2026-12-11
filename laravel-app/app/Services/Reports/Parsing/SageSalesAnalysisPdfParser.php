<?php

namespace App\Services\Reports\Parsing;

use App\Models\Branch;
use App\Services\Reports\ReportParseException;
use DateTimeImmutable;
use Smalot\PdfParser\Parser;

class SageSalesAnalysisPdfParser
{
    public function parse(string $path, ?string $inferredDate = null): array
    {
        $document = (new Parser())->parseFile($path);
        $text = $document->getText();
        if (!preg_match('/Sales Analysis/i', $text) || !preg_match('/Profit\s*%/i', $text)) {
            throw new ReportParseException('PDF is not a supported Sage Evolution Sales Analysis report.');
        }

        $dateRange = $this->dateRange($text);
        $from = $dateRange['from'];
        $to = $dateRange['to'];
        $dateInferred = false;
        if ((!$from || !$to || $from > $to) && $this->validDate($inferredDate)) {
            $from = $to = $inferredDate;
            $dateInferred = true;
        }
        if (!$from || !$to || $from > $to) throw new ReportParseException('The Sage report date range is missing or invalid, and a date could not be inferred from the attachment filename.');
        preg_match('/Project:\s*([^\s\r\n]+)/i', $text, $projectMatch);
        $project = $projectMatch[1] ?? null;

        $items = [];
        $rowProjects = [];
        $totals = null;
        $rows = PdfTextRows::fromDocument($document);
        $columns = $this->columnPositions($rows);
        $branches = Branch::where('active', true)->get();
        foreach ($rows as $row) {
            $cells = $row['cells'];
            $code = null; $description = null; $numeric = []; $rowProject = null;
            foreach ($cells as $cell) {
                $x = $cell['x']; $value = $cell['text'];
                if ($x < 80 && $code === null && !preg_match('/^(Project:|Page\s+\d)/i', $value)) $code = $value;
                elseif ($x >= 80 && $x < 250 && $description === null) $description = $value;
                if (PdfTextRows::number($value) === null) {
                    $label = mb_strtolower(trim($value));
                    $branch = $branches->first(function (Branch $candidate) use ($label) {
                        $names = array_merge(
                            [$candidate->code, $candidate->name],
                            $candidate->aliases ?? [],
                            config('dsr.branch_aliases.'.$candidate->code, []),
                        );
                        return collect($names)->contains(fn ($name) => mb_strtolower(trim((string) $name)) === $label);
                    });
                    if ($branch) $rowProject = $branch->code;
                }
                if ($rowProject === null && $x >= 180 && $x < 250 && PdfTextRows::number($value) === null && preg_match('/^[A-Za-z0-9_-]{2,20}$/', trim($value))) $rowProject = trim($value);
                if (($number = PdfTextRows::number($value)) !== null && $x >= 250) $numeric[] = ['x' => $x, 'value' => $number];
            }

            if ($code !== null && $description !== null) {
                if ($rowProject !== null) $rowProjects[$rowProject] = true;
                $values = $this->mapNumbers($numeric, $columns);
                $items[] = [
                    'item_code' => $code, 'item_description' => $description,
                    'quantity_sold' => $values['quantity'] ?? null, 'sales_amount' => $values['amount'] ?? null,
                    'cost' => $values['cost'] ?? null, 'profit' => $values['profit'] ?? null,
                    'profit_percent' => $values['profit_percent'] ?? null, 'markup_percent' => $values['markup_percent'] ?? null,
                ];
            } elseif ($items && $numeric) {
                $totals = $this->mapNumbers($numeric, $columns);
            }
        }
        if (!$project && count($rowProjects) === 1) $project = array_key_first($rowProjects);
        if (!$items) throw new ReportParseException('No Sage Sales Analysis item rows could be extracted.');
        if (!$totals || !isset($totals['amount'], $totals['cost'], $totals['profit'])) {
            throw new ReportParseException('Sage report totals could not be read from the summary rows.');
        }

        $sumAmount = round(array_sum(array_column($items, 'sales_amount')), 2);
        $sumCost = round(array_sum(array_column($items, 'cost')), 2);
        $sumProfit = round(array_sum(array_column($items, 'profit')), 2);
        $difference = round(max(abs($sumAmount - $totals['amount']), abs($sumCost - $totals['cost']), abs($sumProfit - $totals['profit'])), 2);
        $warnings = $difference > 0.02 ? ['Item totals do not reconcile with the Sage report totals.'] : [];
        if ($dateInferred) $warnings[] = 'The PDF has blank From/To dates; its single-day date was inferred from the attachment filename. Verify this date before relying on daily gross profit.';

        return [
            'date_from' => $from, 'date_to' => $to, 'project_code' => $project,
            'total_quantity' => $totals['quantity'] ?? array_sum(array_column($items, 'quantity_sold')),
            'total_sales_amount' => $totals['amount'], 'total_cost' => $totals['cost'], 'total_profit' => $totals['profit'],
            'profit_percent' => $totals['profit_percent'] ?? null, 'markup_percent' => $totals['markup_percent'] ?? null,
            'reconciliation_difference' => $difference, 'validation_status' => $warnings ? 'review' : 'valid',
            'warnings' => $warnings, 'items' => $items,
            'raw_fields' => ['source_type' => 'sage_sales_analysis', 'source_dates' => $dateRange['source'], 'date_inferred_from_filename' => $dateInferred, 'extracted_page_count' => count($document->getPages())],
        ];
    }

    private function dateRange(string $text): array
    {
        preg_match('/From Date\s*:\s*([^\r\n]+)/i', $text, $fromMatch);
        preg_match('/To Date\s*:\s*([^\r\n]+)/i', $text, $toMatch);
        $source = array_values(array_filter([trim($fromMatch[1] ?? ''), trim($toMatch[1] ?? '')]));
        $from = $this->parseDate($fromMatch[1] ?? null);
        $to = $this->parseDate($toMatch[1] ?? null);

        if (!$from) {
            preg_match_all('/\b(\d{4}-\d{2}-\d{2}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4})\b/', $text, $matches);
            $dates = array_values(array_filter(array_map(fn ($value) => $this->parseDate($value), $matches[1] ?? [])));
            $from = $dates[0] ?? null;
            $to ??= $dates[1] ?? $from;
            if (!$source) $source = array_slice($matches[1] ?? [], 0, 2);
        }

        return ['from' => $from, 'to' => $to ?? $from, 'source' => $source];
    }

    private function parseDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        $value = preg_replace('/\s+/', ' ', $value);
        foreach (['!Y-m-d', '!j M Y', '!d M Y', '!j F Y', '!d F Y', '!d/m/Y', '!j/n/Y', '!d-m-Y', '!j-n-Y', '!m/d/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) return $date->format('Y-m-d');
        }
        return null;
    }

    private function columnPositions(array $rows): array
    {
        $positions = [];
        foreach ($rows as $row) {
            foreach ($row['cells'] as $cell) {
                $label = mb_strtolower(trim(preg_replace('/\s+/', ' ', $cell['text'])));
                $key = match ($label) {
                    'quantity' => 'quantity', 'amount' => 'amount', 'cost' => 'cost', 'profit' => 'profit',
                    'profit %' => 'profit_percent', 'markup %' => 'markup_percent', default => null,
                };
                if ($key) $positions[$key] = $cell['x'];
            }
            if (count($positions) === 6) break;
        }
        return $positions;
    }

    private function mapNumbers(array $numbers, array $columns): array
    {
        $mapped = [];
        foreach ($numbers as $cell) {
            if ($columns) {
                $nearest = null;
                $distance = INF;
                foreach ($columns as $key => $x) {
                    if (abs($cell['x'] - $x) < $distance) { $nearest = $key; $distance = abs($cell['x'] - $x); }
                }
                if ($nearest !== null) $mapped[$nearest] = $cell['value'];
            } elseif ($cell['x'] >= 250 && $cell['x'] < 320) $mapped['quantity'] = $cell['value'];
            elseif ($cell['x'] >= 320 && $cell['x'] < 385) $mapped['amount'] = $cell['value'];
            elseif ($cell['x'] >= 385 && $cell['x'] < 440) $mapped['cost'] = $cell['value'];
            elseif ($cell['x'] >= 440 && $cell['x'] < 490) $mapped['profit'] = $cell['value'];
            elseif ($cell['x'] >= 490 && $cell['x'] < 535) $mapped['profit_percent'] = $cell['value'];
            elseif ($cell['x'] >= 535) $mapped['markup_percent'] = $cell['value'];
        }
        return $mapped;
    }

    private function validDate(?string $date): ?string
    {
        if (!$date) return null;
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
    }
}
