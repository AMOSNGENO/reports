<?php

namespace App\Services\Reports;

use App\Models\DailySalesReport;
use App\Models\EmailAttachment;
use App\Models\Branch;
use App\Models\InventoryValuationReport;
use App\Models\ProcessingError;
use App\Models\ReportType;
use App\Models\SageSalesReport;
use App\Support\Audit;
use App\Services\Reports\Parsing\DailySalesReturnParser;
use App\Services\Reports\Parsing\InventoryValuationPdfParser;
use App\Services\Reports\Parsing\SageSalesAnalysisPdfParser;
use App\Services\Reports\UnsupportedReportAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

class AttachmentIngestionService
{
    public function process(EmailAttachment $attachment, ?array $parsedOverride = null): void
    {
        if (in_array($attachment->status, ['processed', 'review', 'duplicate'], true)) return;
        $absolutePath = Storage::disk('local')->path($attachment->storage_path);
        if (!is_file($absolutePath)) throw new ReportParseException('The saved attachment file is missing from private storage.');
        $extension = strtolower(pathinfo($attachment->original_filename, PATHINFO_EXTENSION));
        $type = $this->classify($absolutePath, $extension);
        $parser = match ($type) {
            'daily_sales_return' => new DailySalesReturnParser(),
            'inventory_valuation' => new InventoryValuationPdfParser(),
            'sage_sales_analysis' => new SageSalesAnalysisPdfParser(),
            default => throw new UnsupportedReportAttachment('Unsupported or unrecognized report attachment type.'),
        };
        $reportType = ReportType::where('key', $type)->firstOrFail();
        $previous = EmailAttachment::where('sha256', $attachment->sha256)
            ->where('report_type_id', $reportType->id)
            ->whereIn('status', ['processed', 'review'])
            ->whereKeyNot($attachment->id)->first();
        if ($previous) {
            $attachment->update(['duplicate_of_id' => $previous->id, 'report_type_id' => $reportType->id, 'status' => 'duplicate', 'processed_at' => now()]);
            return;
        }
        if ($parsedOverride !== null) {
            $parsed = $parsedOverride;
        } elseif ($type === 'sage_sales_analysis') {
            $parsed = $parser->parse($absolutePath, $this->inferredReportDateFromFilename($attachment->original_filename));
        } elseif ($type === 'inventory_valuation') {
            $parsed = $parser->parse($absolutePath, $attachment->original_filename);
        } else {
            $parsed = $parser->parse($absolutePath);
        }
        if ($type === 'sage_sales_analysis' && !empty($parsed['project_code'])) {
            $projectLabel = mb_strtolower(trim((string) $parsed['project_code']));
            $projectBranch = Branch::where('active', true)->get()->first(function (Branch $candidate) use ($projectLabel) {
                $aliases = array_merge(
                    [$candidate->code, $candidate->name],
                    $candidate->aliases ?? [],
                    config('dsr.branch_aliases.'.$candidate->code, []),
                );
                return collect($aliases)->contains(fn ($label) => mb_strtolower(trim((string) $label)) === $projectLabel);
            });
            if ($projectBranch) $parsed['project_code'] = $projectBranch->code;
        }
        if ($type === 'sage_sales_analysis' && empty($parsed['project_code'])) {
            $senderBranch = $attachment->submission?->staff?->branch;
            if ($senderBranch?->active) $parsed['project_code'] = $senderBranch->code;
        }
        if ($type === 'sage_sales_analysis' && empty($parsed['project_code'])) {
            $subject = (string) ($attachment->submission?->subject ?? '');
            if (preg_match('/Daily Sales Report\s+For\s+(.+)$/i', trim($subject), $match)) {
                $branchLabel = mb_strtolower(trim($match[1]));
                $branch = Branch::where('active', true)->get()->first(function (Branch $candidate) use ($branchLabel) {
                    $labels = array_merge([$candidate->code, $candidate->name], $candidate->aliases ?? [], config('dsr.branch_aliases.'.$candidate->code, []));
                    return collect($labels)->contains(fn ($label) => mb_strtolower(trim((string) $label)) === $branchLabel);
                });
                if ($branch) $parsed['project_code'] = $branch->code;
            }
        }
        if ($type === 'sage_sales_analysis' && empty($parsed['project_code'])) {
            $parsed['validation_status'] = 'review';
            $parsed['warnings'][] = 'Branch could not be identified from the Sage PDF, mapped sender, or email subject. Confirm the branch before using these figures.';
        }
        DB::transaction(function () use ($attachment, $parsed, $type, $reportType) {
            $attachment->report_type_id = $reportType->id;
            $attachment->parser_metadata = ['format' => $type];

            if ($type === 'daily_sales_return') {
                $submitter = $attachment->submission?->staff;
                $senderStaffId = $submitter?->id;
                foreach ($parsed as $record) {
                    if ($submitter?->branch_id && $submitter->branch_id !== $record['branch']->id) {
                        $record['validation_status'] = 'review';
                        $record['warnings'][] = 'Sender staff branch does not match the business unit recorded in the workbook.';
                    }
                    $report = DailySalesReport::create([
                        'branch_id' => $record['branch']->id,
                        'staff_submitter_id' => $senderStaffId,
                        'source_attachment_id' => $attachment->id,
                        'business_unit_leader' => $record['business_unit_leader'],
                        'report_date' => $record['report_date'],
                        ...$record['totals'],
                        'notes' => $record['notes'],
                        'reconciliation_difference' => $record['reconciliation_difference'],
                        'validation_status' => $record['validation_status'],
                        'raw_fields' => $record['raw_fields'],
                    ]);
                    foreach ($record['transactions'] as $line) $report->transactions()->create($line);
                    foreach ($record['warnings'] as $warning) {
                        ProcessingError::create([
                            'email_submission_id' => $attachment->email_submission_id,
                            'email_attachment_id' => $attachment->id,
                            'stage' => 'validation', 'status' => 'open', 'error_class' => 'ReportValidation',
                            'message' => $warning, 'attempts' => 1, 'last_attempt_at' => now(),
                        ]);
                    }
                    Audit::record(null, 'daily_sales_report.ingested', 'daily_sales_report', $report->id, null, ['branch_id' => $report->branch_id, 'report_date' => $record['report_date'], 'source_attachment_id' => $attachment->id]);
                }
                $status = collect($parsed)->contains(fn ($record) => $record['validation_status'] === 'review') ? 'review' : 'processed';
            } elseif ($type === 'inventory_valuation') {
                $report = InventoryValuationReport::create([
                    'source_attachment_id' => $attachment->id, 'report_date' => $parsed['report_date'],
                    'snapshot_at' => $parsed['snapshot_at'], 'total_inventory_value' => $parsed['total_inventory_value'],
                    'item_value_sum' => $parsed['item_value_sum'], 'validation_status' => $parsed['validation_status'],
                    'raw_fields' => $parsed['raw_fields'],
                ]);
                $report->items()->createMany($parsed['items']);
                $this->warnings($attachment, $parsed['warnings']);
                Audit::record(null, 'inventory_valuation.ingested', 'inventory_valuation_report', $report->id, null, ['source_attachment_id' => $attachment->id, 'report_date' => $parsed['report_date']]);
                $status = $parsed['validation_status'] === 'review' ? 'review' : 'processed';
            } else {
                $report = SageSalesReport::create([
                    'source_attachment_id' => $attachment->id, 'date_from' => $parsed['date_from'],
                    'date_to' => $parsed['date_to'], 'project_code' => $parsed['project_code'],
                    'total_quantity' => $parsed['total_quantity'], 'total_sales_amount' => $parsed['total_sales_amount'],
                    'total_cost' => $parsed['total_cost'], 'total_profit' => $parsed['total_profit'],
                    'profit_percent' => $parsed['profit_percent'], 'markup_percent' => $parsed['markup_percent'],
                    'reconciliation_difference' => $parsed['reconciliation_difference'],
                    'validation_status' => $parsed['validation_status'], 'raw_fields' => $parsed['raw_fields'],
                ]);
                $report->items()->createMany($parsed['items']);
                $this->warnings($attachment, $parsed['warnings']);
                Audit::record(null, 'sage_sales_analysis.ingested', 'sage_sales_report', $report->id, null, ['source_attachment_id' => $attachment->id, 'date_from' => $parsed['date_from'], 'date_to' => $parsed['date_to']]);
                $status = $parsed['validation_status'] === 'review' ? 'review' : 'processed';
            }

            $attachment->status = $status;
            $attachment->processed_at = now();
            $attachment->save();
        });
    }

    private function classify(string $path, string $extension): string
    {
        if (in_array($extension, ['xlsx', 'xls'], true)) return 'daily_sales_return';
        if ($extension !== 'pdf') return 'unsupported';
        $text = (new Parser())->parseFile($path)->getText();
        if (preg_match('/Sales Analysis/i', $text) && preg_match('/Profit\s*%/i', $text)) return 'sage_sales_analysis';
        if (preg_match('/Inventory\s+Valuation/i', $text)) return 'inventory_valuation';
        return 'unsupported';
    }

    private function inferredReportDateFromFilename(string $filename): ?string
    {
        if (preg_match('/(?<!\d)(20\d{2})(\d{2})(\d{2})(?!\d)/', $filename, $match)) {
            $date = \DateTimeImmutable::createFromFormat('!Ymd', $match[1].$match[2].$match[3]);
            if ($date && $date->format('Ymd') === $match[1].$match[2].$match[3]) return $date->format('Y-m-d');
        }

        if (preg_match('/(?<!\d)(\d{1,2})[_\-\s]([A-Za-z]{3,9})[_\-\s](20\d{2})(?!\d)/', $filename, $match)) {
            foreach (['!j-M-Y', '!j-F-Y'] as $format) {
                $date = \DateTimeImmutable::createFromFormat($format, $match[1].'-'.$match[2].'-'.$match[3]);
                if (!$date) continue;
                $errors = \DateTimeImmutable::getLastErrors();
                $month = mb_strtolower($match[2]);
                $validMonth = mb_strtolower($date->format('F')) === $month || mb_strtolower($date->format('M')) === $month;
                if ((!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                    && (int) $date->format('j') === (int) $match[1]
                    && $date->format('Y') === $match[3]
                    && $validMonth) {
                    return $date->format('Y-m-d');
                }
            }
        }

        return null;
    }

    private function warnings(EmailAttachment $attachment, array $warnings): void
    {
        foreach ($warnings as $warning) {
            ProcessingError::create([
                'email_submission_id' => $attachment->email_submission_id,
                'email_attachment_id' => $attachment->id,
                'stage' => 'validation', 'status' => 'open', 'error_class' => 'ReportValidation',
                'message' => $warning, 'attempts' => 1, 'last_attempt_at' => now(),
            ]);
        }
    }
}
