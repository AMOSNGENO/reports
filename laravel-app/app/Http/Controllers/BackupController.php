<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BackupController extends Controller
{
    public function download()
    {
        abort_unless(auth()->user()->isDirector(), 403);
        abort_unless(DB::connection()->getDriverName() === 'sqlite', 501, 'Database downloads are available for SQLite deployments.');

        $directory = storage_path('app/private/backups');
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        $path = $directory.DIRECTORY_SEPARATOR.'reports-'.now()->format('Ymd-His').'-'.Str::random(5).'.sqlite';
        DB::statement('VACUUM INTO ?', [$path]);

        return response()->download($path, 'daily-sales-backup-'.now()->format('Y-m-d').'.sqlite')->deleteFileAfterSend(true);
    }
}
