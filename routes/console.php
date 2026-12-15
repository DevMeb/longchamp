<?php

use Illuminate\Support\Facades\Schedule;

// Heures de Paris (config/app.php, schedule_timezone). Les tâches de nuit de l'hôtel
// (factures, alertes) s'ajoutent aux étapes 3 et 4 du lot 1.
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->dailyAt('04:30');
