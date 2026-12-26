<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Laravel Scheduler berjalan tiap menit (SPEC §3 & NFR-05)
Schedule::command('ringbook:proses-otomatis')->everyMinute();
