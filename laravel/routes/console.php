<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('legacy.goals.notification_delivery_enabled')
    && config('legacy.database.writes_enabled')
    && ! config('legacy.database.read_only')) {
    Schedule::command('migration:goals-notify --apply')
        ->everyFiveMinutes()
        ->withoutOverlapping(10)
        ->onOneServer()
        ->when(static fn (): bool => DB::connection('legacy')->table('options')
            ->where('name', 'goals_notification_owner')
            ->value('value') === 'laravel');
}
