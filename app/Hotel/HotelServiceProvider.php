<?php

namespace App\Hotel;

use App\Hotel\Console\CreateDueInvoicesCommand;
use App\Hotel\Console\GenerateAlertsCommand;
use App\Hotel\Console\ImportRoomsCommand;
use App\Hotel\Console\ReissueInvoicesCommand;
use App\Hotel\Console\RenameRoomsCommand;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Monitoring\Actions\ReportFailure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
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
        Relation::morphMap([
            'hotel.chambre' => Room::class,
            'hotel.personne' => Person::class,
            'hotel.sejour' => Stay::class,
            'hotel.facture' => Invoice::class,
            'hotel.paiement' => Payment::class,
            'hotel.remboursement' => Refund::class,
            'hotel.caution' => Deposit::class,
            'hotel.contrat' => Contract::class,
            'hotel.etat_lieux' => Inspection::class,
            'hotel.etat_lieux_element' => InspectionItem::class,
        ]);

        // Règle de l'hôtel non respectée : retour sur l'écran avec son message (Inertia garde la saisie), rien dans les erreurs
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->dontReport(HotelRuleException::class);
                $handler->renderable(fn (HotelRuleException $regle, Request $request) => $request->expectsJson()
                    ? response()->json(['message' => $regle->getMessage()], 422)
                    : back()->with('error', $regle->getMessage()));
            }
        });

        Route::middleware(['web', 'auth', 'can:hotel.acceder'])
            ->prefix('hotel')
            ->name('hotel.')
            ->group(base_path('routes/hotel.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([ImportRoomsCommand::class, CreateDueInvoicesCommand::class, GenerateAlertsCommand::class, ReissueInvoicesCommand::class, RenameRoomsCommand::class]);
            // Après minuit à Paris ; en cas d'échec, l'accueil rattrape à la première ouverture
            $this->app->booted(function (): void {
                $echec = fn (string $tache) => fn () => $this->app->make(ReportFailure::class)->handle("tâche de nuit en échec ({$tache})");
                $schedule = $this->app->make(Schedule::class);
                // Sans withoutOverlapping : ce verrou est en base, et une base en panne empêcherait onFailure de prévenir.
                // Les deux tâches sont relançables et verrouillent chaque séjour.
                $schedule->command('hotel:factures')->dailyAt('01:00')->onFailure($echec('factures'));
                // Après les factures, dont elles dépendent
                $schedule->command('hotel:alertes')->dailyAt('01:30')->onFailure($echec('alertes'));
            });
        }
    }
}
