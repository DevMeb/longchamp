<?php

namespace App\Monitoring;

use App\Monitoring\Actions\ReportFailure;
use App\Monitoring\Console\CheckBackupCommand;
use App\Monitoring\Console\NoteBackupCommand;
use App\Monitoring\Console\TestFailureMailCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Throwable;

/** Socle commun : prévenir Mehdi quand une tâche de nuit, une tâche en file ou la sauvegarde échoue. */
class MonitoringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Queue::failing(fn (JobFailed $echec) => $this->app->make(ReportFailure::class)->handle('tâche en file en échec ('.class_basename($echec->job->resolveName()).')'));

        // Base injoignable : le planificateur lui-même s'arrête, aucun onFailure ne serait appelé
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->reportable(function (Throwable $erreur): void {
                    if (new LostConnectionDetector()->causedByLostConnection($erreur)) {
                        $this->app->make(ReportFailure::class)->handle('base de données injoignable');
                    }
                });
            }
        });
        if ($this->app->runningInConsole()) {
            $this->commands([CheckBackupCommand::class, NoteBackupCommand::class, TestFailureMailCommand::class]);
            $this->app->booted(fn () => $this->app->make(Schedule::class)->command('sauvegarde:verifier')->dailyAt('07:00')->environments('production')
                ->onFailure(fn () => $this->app->make(ReportFailure::class)->handle('sauvegarde de nuit absente')));
        }
    }
}
