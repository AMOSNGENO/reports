<?php

namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Support\Audit;

class ReportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isDirector(), 403, 'Branch reports are processed from the reporting mailbox.');
        $data = $request->validate([
            'branch' => ['required', 'string', 'in:'.implode(',', array_keys(config('dsr.branches')))],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'gp' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'grand' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'banked' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'devices' => ['nullable', 'string', 'max:10000'],
        ]);

        abort_unless($user->isDirector(), 403);

        $devices = collect(preg_split('/\r\n|\r|\n/', $data['devices'] ?? ''))
            ->map(fn ($device) => trim($device))->filter()->values()->all();

        DB::transaction(function () use ($data, $devices, $user) {
            $existing = Report::where('branch', $data['branch'])->whereDate('date', $data['date'])->lockForUpdate()->first();
            if ($existing) {
                DB::table('report_history')->insert([
                    'branch' => $existing->branch, 'date' => $existing->date->toDateString(),
                    'previous_gp' => $existing->gp, 'previous_grand' => $existing->grand,
                    'previous_banked' => $existing->banked, 'previous_devices' => json_encode($existing->devices),
                    'changed_by' => $user->id, 'changed_at' => now(),
                ]);
                $existing->update(['gp' => $data['gp'], 'grand' => $data['grand'], 'banked' => $data['banked'], 'devices' => $devices, 'created_by' => $user->id]);
            } else {
                Report::create(['branch' => $data['branch'], 'date' => $data['date'], 'gp' => $data['gp'], 'grand' => $data['grand'], 'banked' => $data['banked'], 'devices' => $devices, 'created_by' => $user->id]);
            }
        });

        $report = Report::where('branch', $data['branch'])->whereDate('date', $data['date'])->firstOrFail();
        Audit::record($user->id, 'legacy_daily_report.saved', 'report', $report->id, null, ['branch'=>$report->branch,'date'=>$report->date->toDateString(),'gp'=>$report->gp,'grand'=>$report->grand,'banked'=>$report->banked]);
        $directorEmails = \App\Models\User::where('role', 'director')->where('active', true)->whereNotNull('email')->pluck('email')->filter()->unique()->all();
        $mailHost = config('mail.mailers.smtp.host');
        $notice = 'Daily report saved successfully.';
        if (!$mailHost || !config('mail.from.address') || !$directorEmails) {
            $notice .= ' Email notification is pending SMTP and active director email configuration.';
        } else {
            $body = implode("\n", [
                'Daily sales report received', 'Branch: '.$report->branch, 'Report date: '.$report->date->toDateString(),
                'Submitted by: '.$user->username, 'Gross profit: KSh '.number_format((float) $report->gp, 2),
                'Daily GP target: KSh '.number_format(config('dsr.branches.'.$report->branch, 0), 2),
                'Grand total sales: KSh '.number_format((float) $report->grand, 2),
                'Total bankings: KSh '.number_format((float) $report->banked, 2),
                'Variance (sales less bankings): KSh '.number_format((float) $report->grand - (float) $report->banked, 2),
                'Devices sold ('.count($report->devices ?? []).'): '.(count($report->devices ?? []) ? implode(', ', $report->devices) : 'None recorded'),
            ]);
            try {
                Mail::raw($body, function ($message) use ($directorEmails, $report) {
                    $message->to($directorEmails)->subject('Daily sales report - '.$report->branch.' - '.$report->date->toDateString());
                });
                if ($user->email) {
                    Mail::raw("Your daily report has been submitted successfully.\n\n".$body, function ($message) use ($user, $report) {
                        $message->to($user->email)->subject('Report submission confirmation - '.$report->branch.' - '.$report->date->toDateString());
                    });
                }
                $notice .= ' Email notification sent.';
            } catch (\Throwable $exception) {
                Log::warning('Report email could not be sent.', ['report_id' => $report->id, 'exception' => $exception->getMessage()]);
                $notice .= ' Email could not be sent; the report is saved and the mail settings need attention.';
            }
        }

        return redirect()->route('dashboard', ['date' => $data['date']])->with('status', $notice);
    }
}
