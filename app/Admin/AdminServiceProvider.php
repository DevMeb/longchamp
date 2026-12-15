<?php

namespace App\Admin;

use App\Admin\Console\CheckAdminCommand;
use App\Admin\Policies\ContactMessagePolicy;
use App\Contact\Models\ContactMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Tout ce que la brique admin ajoute au socle passe par ici (routes, policies, commandes),
 * pour que scripts/retirer-admin.sh puisse la retirer sans toucher au reste.
 */
class AdminServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(ContactMessage::class, ContactMessagePolicy::class);

        Route::middleware('web')->group(base_path('routes/admin.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([CheckAdminCommand::class]);
        }
    }
}
