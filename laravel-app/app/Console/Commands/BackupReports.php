<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackupReports extends Command
{
    protected $signature = 'dsr:backup';
    protected $description = 'Create a consistent SQLite backup and remove backups older than 30 days';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('Scheduled file backups are available for SQLite deployments. Configure database backups at the hosting provider for other databases.');
            return self::FAILURE;
        }
        $directory = storage_path('app/private/backups');
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        $path = $directory.DIRECTORY_SEPARATOR.'reports-'.now()->format('Ymd-His').'.sqlite';
        DB::statement('VACUUM INTO ?', [$path]);
        foreach (glob($directory.DIRECTORY_SEPARATOR.'reports-*.sqlite') ?: [] as $backup) {
            if (filemtime($backup) < now()->subDays(30)->timestamp) @unlink($backup);
        }
        $this->info('Daily reports backup created.');
        return self::SUCCESS;
    }
}
