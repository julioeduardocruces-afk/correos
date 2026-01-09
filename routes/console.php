<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| Definición del scheduler para tareas automáticas del sistema.
|
*/

// Procesar cola de emails cada minuto
Schedule::command('email:process-queue --batch=100')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

// Activar campañas programadas cada minuto
Schedule::command('campaigns:activate-scheduled')
    ->everyMinute()
    ->withoutOverlapping();

// Resetear contadores diarios a medianoche
Schedule::command('senders:reset-daily-counters')
    ->dailyAt('00:00');

// Limpieza de datos antiguos (semanal)
Schedule::command('system:cleanup --days=90')
    ->weekly()
    ->sundays()
    ->at('03:00');
