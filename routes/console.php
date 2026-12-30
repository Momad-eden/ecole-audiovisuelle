<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Supervision : tâches de fond en échec ou file d'attente arrêtée → e-mail à la personne d'astreinte (ALERT_EMAIL).
Schedule::command('emsi:health')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('emsi:purge-candidatures')->dailyAt('03:00')->withoutOverlapping();
