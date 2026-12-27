<?php

use App\Services\ContentSyncService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(ContentSyncService::class)->syncAll();
})->name('sync-content')
    ->dailyAt('02:00')
    ->withoutOverlapping();
