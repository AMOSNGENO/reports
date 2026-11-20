<?php

namespace App\Console\Commands;

use App\Services\Reports\DsrV2Workbook;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BuildReportingWorkbook extends Command
{
    protected $signature = 'reports:build-workbook';
    protected $description = 'Update the latest DSR v2 Excel workbook';

    public function handle(DsrV2Workbook $generator): int
    {
        $workbook = $generator->generate();
        $path = 'reports/consolidated.xlsx';
        Storage::disk('local')->makeDirectory('reports');
        $temporary = tempnam(sys_get_temp_dir(), 'tricom-report-');
        try {
            $generator->write($workbook, $temporary);
            Storage::disk('local')->put($path, file_get_contents($temporary));
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
        $this->info("Updated private workbook at storage/app/private/{$path}.");
        return self::SUCCESS;
    }
}
