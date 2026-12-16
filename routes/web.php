<?php

use App\Http\Controllers\AttentionMuteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FindingReviewController;
use App\Http\Controllers\FixtureScanController;
use App\Http\Controllers\IncidentContactController;
use App\Http\Controllers\PublicScanController;
use App\Http\Controllers\PublicScanSessionController;
use App\Http\Controllers\PublicScheduleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScanEvidenceController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TargetHealthCheckController;
use App\Http\Controllers\TargetPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('scans', [ScanEvidenceController::class, 'index'])->name('scans.index');
    Route::get('scans/{scan}', [ScanEvidenceController::class, 'show'])->name('scans.show');
    Route::get('scans/{scan}/pdf', [ScanEvidenceController::class, 'pdf'])->name('scans.pdf');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports.pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('reports.xlsx', [ReportController::class, 'xlsx'])->name('reports.xlsx');
    Route::post('findings/{finding}/review', [FindingReviewController::class, 'store'])->name('findings.review');
    Route::post('public-scan-sessions', [PublicScanSessionController::class, 'store'])->name('public-scan-sessions.store');
    Route::post('public-scan-sessions/{session}/revoke', [PublicScanSessionController::class, 'revoke'])->name('public-scan-sessions.revoke');
    Route::get('schedule', [PublicScheduleController::class, 'show'])->name('public-schedule.show');
    Route::put('schedule', [PublicScheduleController::class, 'update'])->name('public-schedule.update');
    Route::get('contacts', [IncidentContactController::class, 'edit'])->name('contacts.edit');
    Route::put('contacts', [IncidentContactController::class, 'update'])->name('contacts.update');
    Route::post('contacts/{type}/test-telegram', [IncidentContactController::class, 'testTelegram'])->name('contacts.test-telegram');
    Route::post('attention-mutes', [AttentionMuteController::class, 'store'])->name('attention-mutes.store');
    Route::delete('attention-mutes/{mute}', [AttentionMuteController::class, 'destroy'])->name('attention-mutes.destroy');
    Route::post('targets/{target}/scans/fixture', [FixtureScanController::class, 'store'])->name('targets.scans.fixture');
    Route::post('targets/{target}/scans/public', [PublicScanController::class, 'store'])->name('targets.scans.public');
    Route::post('targets/{target}/scans/public-all', [PublicScanController::class, 'storeAll'])->name('targets.scans.public-all');
    Route::post('targets/{target}/checks/availability', [TargetHealthCheckController::class, 'storeAvailability'])->name('targets.checks.availability');
    Route::post('targets/{target}/checks/certificate', [TargetHealthCheckController::class, 'storeCertificate'])->name('targets.checks.certificate');
    Route::post('targets/{target}/pages', [TargetPageController::class, 'store'])->name('targets.pages.store');
    Route::delete('targets/{target}/pages/{page}', [TargetPageController::class, 'destroy'])->name('targets.pages.destroy');
    Route::post('targets/{target}/apply-redirect-path', [TargetController::class, 'applyRedirectPath'])->name('targets.apply-redirect-path');
    Route::post('targets/{target}/activate', [TargetController::class, 'activate'])->name('targets.activate');
    Route::resource('targets', TargetController::class);
});

require __DIR__.'/settings.php';
