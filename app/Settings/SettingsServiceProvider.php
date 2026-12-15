<?php

namespace App\Settings;

use App\Settings\Console\DefineEstablishmentCommand;
use Illuminate\Support\ServiceProvider;

/** Socle commun : réglages de l'établissement. */
class SettingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([DefineEstablishmentCommand::class]);
        }
    }
}
