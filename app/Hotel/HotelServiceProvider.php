<?php

namespace App\Hotel;

use App\Hotel\Console\ImportRoomsCommand;
use App\Hotel\Models\Room;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Hôtel. Tout ce qu'il ajoute à l'application est branché ici (routes, commandes) : retirer le
 * module = retirer ce fournisseur, app/Hotel, routes/hotel.php, ses pages Vue et ses tables `hotel_*`.
 * Le socle commun ne dépend jamais de lui.
 */
class HotelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Nom enregistré dans les tables communes (journal, documents), indépendant du nom de la classe
        Relation::morphMap(['hotel.chambre' => Room::class]);

        Route::middleware(['web', 'auth', 'can:hotel.acceder'])
            ->prefix('hotel')
            ->name('hotel.')
            ->group(base_path('routes/hotel.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([ImportRoomsCommand::class]);
        }
    }
}
