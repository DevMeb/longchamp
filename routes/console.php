<?php

use Illuminate\Support\Facades\Schedule;

// Heures de Paris (config/app.php, schedule_timezone). Les tâches de nuit de l'hôtel
// sont déclarées par App\Hotel\HotelServiceProvider.
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->dailyAt('04:30');
