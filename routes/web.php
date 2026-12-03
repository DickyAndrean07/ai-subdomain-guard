<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FindingReviewController;
use App\Http\Controllers\FixtureScanController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScanEvidenceController;
use App\Http\Controllers\TargetController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('scans', [ScanEvidenceController::class, 'index'])->name('scans.index');
    Route::get('scans/{scan}', [ScanEvidenceController::class, 'show'])->name('scans.show');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports.pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::post('findings/{finding}/review', [FindingReviewController::class, 'store'])->name('findings.review');
    Route::post('targets/{target}/scans/fixture', [FixtureScanController::class, 'store'])->name('targets.scans.fixture');
    Route::post('targets/{target}/activate', [TargetController::class, 'activate'])->name('targets.activate');
    Route::resource('targets', TargetController::class);
});

require __DIR__.'/settings.php';
