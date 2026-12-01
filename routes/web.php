<?php

use App\Http\Controllers\FixtureScanController;
use App\Http\Controllers\TargetController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::post('targets/{target}/scans/fixture', [FixtureScanController::class, 'store'])->name('targets.scans.fixture');
    Route::post('targets/{target}/activate', [TargetController::class, 'activate'])->name('targets.activate');
    Route::resource('targets', TargetController::class);
});

require __DIR__.'/settings.php';
