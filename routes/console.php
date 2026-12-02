<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reservations:expirer')->everyMinute();
Schedule::command('reservations:rappels')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('departs:evaluer-seuil')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => \App\Services\SasPay::estConfigure() && app(\App\Services\SasPay::class)->verifierEnAttente())->name('saspay-verifier')->everyFiveMinutes()->withoutOverlapping();
