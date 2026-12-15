<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Factures à créer pour tous les séjours. Un séjour en erreur n'empêche pas les autres. */
class CreateAllDueInvoices
{
    public function __construct(private readonly CreateDueInvoices $createDueInvoices) {}

    /** @return array{creees: int, erreurs: int} */
    public function handle(): array
    {
        $bilan = ['creees' => 0, 'erreurs' => 0];

        foreach (Stay::where('status', StayStatus::Active)->where('kind', StayKind::Monthly)->orderBy('id')->get() as $stay) {
            try {
                $bilan['creees'] += $this->createDueInvoices->handle($stay);
            } catch (Throwable $erreur) {
                report($erreur);
                $bilan['erreurs']++;
            }
        }

        if ($bilan['erreurs'] === 0) {
            Cache::put($this->cle(), true, now()->addDay());
        }

        return $bilan;
    }

    /** Secours à l'ouverture de l'application : ne fait rien si la tâche de nuit a tourné aujourd'hui. */
    public function ifNotDoneToday(): void
    {
        if (! Cache::has($this->cle())) {
            $this->handle();
        }
    }

    private function cle(): string
    {
        return 'hotel.factures.'.HotelCalendar::today()->toDateString();
    }
}
