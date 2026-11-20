<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportingAdminController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('reports', [ReportController::class, 'store'])->name('reports.store');
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::patch('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::get('reports/export', [ExportController::class, 'month'])->name('reports.export');
    Route::get('reports/backup', [BackupController::class, 'download'])->name('reports.backup');
    Route::get('reports/workbook', [ReportingAdminController::class, 'workbook'])->name('reports.workbook');
    Route::get('admin/reporting', [ReportingAdminController::class, 'index'])->name('reporting.admin');
    Route::post('admin/reporting/check-inbox', [ReportingAdminController::class, 'checkInbox'])->name('reporting.inbox.check');
    Route::post('admin/staff', [ReportingAdminController::class, 'saveStaff'])->name('reporting.staff.store');
    Route::post('admin/upload', [ReportingAdminController::class, 'upload'])->name('reporting.upload');
    Route::post('admin/workbook-baseline', [ReportingAdminController::class, 'importWorkbookBaseline'])->name('reporting.workbook-baseline.import');
    Route::put('admin/staff/{staff}', [ReportingAdminController::class, 'saveStaff'])->name('reporting.staff.update');
    Route::post('admin/attachments/{attachment}/retry', [ReportingAdminController::class, 'retry'])->name('reporting.attachments.retry');
    Route::post('admin/errors/{error}/resolve', [ReportingAdminController::class, 'resolve'])->name('reporting.errors.resolve');
    Route::get('admin/attachments/{attachment}/download', [ReportingAdminController::class, 'downloadAttachment'])->name('reporting.attachments.download');
});

require __DIR__.'/settings.php';
