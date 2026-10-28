<?php

use App\Http\Controllers\Reports\ReportController;
use Illuminate\Support\Facades\Route;

// Reporting module. Which reports a person sees, and which records inside them, follows the same
// permissions and data scope as the modules the reports read from (see App\Reports\ReportQueries).
Route::middleware(['auth', 'verified', 'can:reports.view'])->prefix('reports')->name('reports.')->group(function (): void {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('/{report}', [ReportController::class, 'show'])->where('report', '[a-z0-9-]+')->name('show');
    Route::get('/{report}/export', [ReportController::class, 'export'])->where('report', '[a-z0-9-]+')->middleware('can:reports.export')->name('export');
});
