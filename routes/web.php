<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
  use App\Http\Controllers\ContactController;
  use App\Http\Controllers\CustomerController;
  use App\Http\Controllers\LeadController;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', fn () => Inertia::render('dashboard/index'))
        ->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

        Route::resource('leads', LeadController::class)->except(['destroy']);
Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');

Route::resource('contacts', ContactController::class)->except(['show', 'destroy']);

Route::resource('customers', CustomerController::class)->except(['destroy']);
Route::patch('customers/{customer}/status', [CustomerController::class, 'updateStatus'])->name('customers.status');

});
