<?php

namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function month(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = $data['month'].'-01';
        $end = now()->parse($start)->endOfMonth()->toDateString();
        $branches = $request->user()->isDirector() ? array_keys(config('dsr.branches')) : [$request->user()->branch];
        $rows = Report::whereIn('branch', $branches)->whereBetween('date', [$start, $end])->orderBy('date')->orderBy('branch')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Branch', 'Gross profit (KSh)', 'Grand sales (KSh)', 'Banked (KSh)', 'Devices sold']);
            foreach ($rows as $report) {
                fputcsv($out, [$report->date->toDateString(), $report->branch, $report->gp, $report->grand, $report->banked, implode('; ', $report->devices ?? [])]);
            }
            fclose($out);
        }, 'daily-sales-'.$data['month'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
