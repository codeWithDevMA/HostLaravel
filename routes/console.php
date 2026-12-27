<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prune expired ePass cache rows from the database cache table.
// ONLY deletes rows whose `expiration` timestamp is already in the past.
// Active (newest) rows are NEVER touched.
Schedule::command('epass:prune-cache')
    ->everyMinute()
    ->before(function () {
        Log::channel('daily')->info('[epass:prune-cache] Scheduler triggered — starting prune run.', [
            'time' => now()->toDateTimeString(),
        ]);
    })
    ->after(function () {
        Log::channel('daily')->info('[epass:prune-cache] Prune run completed.', [
            'time' => now()->toDateTimeString(),
        ]);
    })
    ->appendOutputTo(storage_path('logs/epass-prune.log'));
