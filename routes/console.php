<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('outreach:send')->daily();
Schedule::command('outreach:cleanup-stuck')->everyFifteenMinutes();
Schedule::command('cv:prune-retention')->daily();
