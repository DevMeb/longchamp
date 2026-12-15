<?php

namespace App\Providers;

use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Production : jamais de seeder (règle du projet), ni de migrate:fresh, db:wipe, rollback…
        SeedCommand::prohibit($this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }
}
