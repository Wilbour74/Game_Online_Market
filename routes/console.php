<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('auth:clear-resets')->daily();
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
Schedule::command('payment-checkouts:expire')->everyMinute()->withoutOverlapping();
Schedule::command('disputes:expire')->hourly()->withoutOverlapping();
Schedule::command('seller-profiles:purge')->daily();
