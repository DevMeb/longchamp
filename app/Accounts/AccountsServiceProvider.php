<?php

namespace App\Accounts;

use App\Accounts\Console\DefineAccountCommand;
use App\Accounts\Console\SyncRolesCommand;
use Illuminate\Support\ServiceProvider;

/** Socle commun : comptes, rôles et permissions. */
class AccountsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncRolesCommand::class, DefineAccountCommand::class]);
        }
    }
}
