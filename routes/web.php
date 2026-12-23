<?php

use App\Http\Middleware\EnsureEmailIsString;
use App\Livewire\Reports\Create;
use App\Livewire\Reports\Edit;
use App\Livewire\Reports\Index;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('/mapa', 'outages.map')->name('outages.map');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    // Throttle first: malformed requests must count towards the limit too.
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware(['throttle:register', EnsureEmailIsString::class])
        ->name('register.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/reports', [Index::class, '__invoke'])->name('reports.index');
    Route::get('/reports/create', [Create::class, '__invoke'])->name('reports.create');
    Route::get('/reports/{outage}/edit', [Edit::class, '__invoke'])->name('reports.edit');
});
