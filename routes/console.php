<?php

use App\Jobs\ExpireOutages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Persists the expiration of due outages every minute (D04, D17).
// Reading already hides them (Outage::scopeActive); this only catches the
// stored status up for history and statistics.
Schedule::job(new ExpireOutages)
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();
