<?php

namespace App\Hotel;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Hôtel. Tout ce qu'il ajoute à l'application est branché ici (routes, puis commandes et
 * policies) : retirer le module = retirer ce fournisseur, app/Hotel, routes/hotel.php, ses pages Vue
 * et ses tables `hotel_*`. Le socle commun ne dépend jamais de lui.
 */
class HotelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware(['web', 'auth', 'can:hotel.acceder'])
            ->prefix('hotel')
            ->name('hotel.')
            ->group(base_path('routes/hotel.php'));
    }
}
