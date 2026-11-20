<?php

namespace App\Console\Commands;

use App\Models\Report;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PDO;

class ImportLegacyData extends Command
{
    protected $signature = 'dsr:import-legacy {--source= : Path to the existing reports.sqlite database}';
    protected $description = 'Import existing branch accounts, reports and report history without changing the source database';

    public function handle(): int
    {
        $source = $this->option('source') ?: base_path('../data/reports.sqlite');
        if (!is_file($source)) {
            $this->error("Legacy database not found: {$source}");
            return self::FAILURE;
        }
        if (User::exists() || Report::exists()) {
            $this->error('The Laravel database already contains users or reports; import stopped to avoid duplicates.');
            return self::FAILURE;
        }

        $legacy = new PDO('sqlite:'.$source, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $legacy->exec('PRAGMA query_only = ON');
        $users = $legacy->query('SELECT id, username, email, role, branch, active, created_at FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $reports = $legacy->query('SELECT id, branch, date, gp, grand, banked, devices_json, created_by, updated_at FROM reports ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $history = $legacy->query('SELECT id, branch, date, previous_gp, previous_grand, previous_banked, previous_devices_json, changed_by, changed_at FROM report_history ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

        DB::transaction(function () use ($users, $reports, $history) {
            foreach ($users as $row) {
                DB::table('users')->insert([
                    'id' => $row['id'], 'name' => $row['username'], 'username' => $row['username'],
                    'email' => $row['email'] ?: null, 'password' => Hash::make(Str::random(64)),
                    'role' => $row['role'], 'branch' => $row['branch'], 'active' => (bool) $row['active'],
                    'email_verified_at' => now(), 'created_at' => $row['created_at'], 'updated_at' => now(),
                ]);
            }
            foreach ($reports as $row) {
                DB::table('reports')->insert([
                    'id' => $row['id'], 'branch' => $row['branch'], 'date' => $row['date'],
                    'gp' => $row['gp'], 'grand' => $row['grand'], 'banked' => $row['banked'],
                    'devices' => $row['devices_json'], 'created_by' => $row['created_by'],
                    'created_at' => $row['updated_at'], 'updated_at' => $row['updated_at'],
                ]);
            }
            foreach ($history as $row) {
                DB::table('report_history')->insert([
                    'id' => $row['id'], 'branch' => $row['branch'], 'date' => $row['date'],
                    'previous_gp' => $row['previous_gp'], 'previous_grand' => $row['previous_grand'],
                    'previous_banked' => $row['previous_banked'], 'previous_devices' => $row['previous_devices_json'],
                    'changed_by' => $row['changed_by'], 'changed_at' => $row['changed_at'],
                ]);
            }
        });

        $this->info('Imported '.count($users).' accounts, '.count($reports).' daily reports and '.count($history).' revisions.');
        $this->warn('Imported accounts received new random passwords. Reset passwords in director account management before those users sign in.');
        $this->line('The source database was opened read-only and was not modified.');

        return self::SUCCESS;
    }
}
