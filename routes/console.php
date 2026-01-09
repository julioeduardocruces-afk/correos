<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| Configuración del scheduler.
| Solo se necesita un cron en el servidor:
|
| * * * * * cd /path/to/correos && php artisan schedule:run >> /dev/null 2>&1
|
| O ejecutar directamente el comando master:
|
| * * * * * cd /path/to/correos && php artisan cron:master >> /dev/null 2>&1
|
*/

// Comando master que ejecuta todas las tareas
Schedule::command('cron:master --batch=100')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/cron-master.log'));
