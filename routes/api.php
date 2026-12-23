<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\OutageController;
use Illuminate\Support\Facades\Route;

// The /api prefix is added by bootstrap/app.php; the name prefix is not
// automatic and map.blade.php already resolves api.v1.outages.index.
// No auth middleware: the api group only brings SubstituteBindings.
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/outages', OutageController::class)
        ->middleware('throttle:map')
        ->name('outages.index');
});
