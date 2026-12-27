<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

if (App\Services\OdooKeyRotation::enabled()) {
    $rotation = Schedule::command('odoo:rotate-key')->hourlyAt(7)->withoutOverlapping(10);
    if (app()->isProduction()) {
        $rotation->onOneServer();
    }
}

if (config('odoo.scheduled_sync')) {
    $sync = Schedule::command('odoo:refresh')->everyFifteenMinutes()->withoutOverlapping(30);
    if (app()->isProduction()) {
        $sync->onOneServer();
    }
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
