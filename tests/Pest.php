<?php

/*
| Pest (squelette DevMeb). Les tests existants sont des classes PHPUnit : Pest les exécute tels quels.
| Les nouveaux tests peuvent s'écrire en Pest (`test()`, `it()`, `expect()`). Ceux de tests/Feature et
| tests/Browser utilisent l'application Laravel (Tests\TestCase), ceux de tests/Unit non.
| tests/Browser : tests navigateur (Chromium), lancés par `make browser`, pas par `make test`.
*/

use App\Hotel\Actions\CheckIn;
use App\Hotel\Actions\RecordPayment;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Settings\Models\Establishment;
use Carbon\CarbonImmutable;
use Pest\Browser\Api\Webpage;
use Tests\TestCase;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

pest()->extend(TestCase::class)->in('Feature', 'Browser');

/**
 * Ouvre une page dans le navigateur, sur ordinateur ou sur mobile (jeu de données « appareils »),
 * et attend la fin des chargements : le composant de page Inertia arrive par un import
 * asynchrone, après l'événement `load` ; une vérification immédiate pourrait passer avant le rendu.
 *
 * Pas de type de retour natif : Pest renvoie à l'exécution un mandataire (AwaitableWebpage,
 * `@mixin Webpage`) qui réessaie chaque assertion jusqu'au délai, alors que ses signatures
 * annoncent Webpage. Le PHPDoc suit ces signatures (méthodes vérifiées par Larastan).
 *
 * @return Webpage
 */
function ouvrir(string $url, string $appareil)
{
    $page = $appareil === 'mobile' ? visit($url)->on()->mobile() : visit($url);

    return $page->waitForEvent('networkidle');
}

dataset('appareils', ['ordinateur', 'mobile']);

/** Jour de l'hôtel, au format des dates de la base. */
function jour(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'UTC');
}

/** Fait entrer un locataire fictif le jour même (ou à $arrivee), premier loyer et caution payés, état des lieux terminé et contrat signé. */
function entrer(int $loyerCents = 45_000, ?Room $room = null, ?string $arrivee = null, CafStatus $caf = CafStatus::None, ?Person $person = null, bool $etatDesLieux = true): Stay
{
    $stay = app(CheckIn::class)->handle(
        $room ?? Room::factory()->create(),
        $person ?? Person::factory()->create(),
        occupants: 1,
        rentCents: $loyerCents,
        startDate: $arrivee === null ? HotelCalendar::today() : jour($arrivee),
        caf: $caf,
        depositCents: 30_000,
        paidCents: $loyerCents,
        method: PaymentMethod::Cash,
    );
    if ($etatDesLieux) {
        $inspection = Inspection::create([
            'stay_room_id' => $stay->currentOccupation?->id, 'direction' => InspectionDirection::Entry, 'keys_count' => 1, 'badges_count' => 1,
            'mode' => InspectionMode::Refused, 'closed_at' => now(), 'completed_at' => now(),
        ]);
        Contract::create(['number' => "C-ESSAI-{$stay->id}", 'stay_id' => $stay->id, 'inspection_id' => $inspection->id, 'mode' => InspectionMode::Screen, 'print_data' => [], 'completed_at' => now()]);
    }

    return $stay;
}

function payer(Stay $stay, int $cents, PayerKind $qui = PayerKind::Tenant, PaymentMethod $comment = PaymentMethod::Transfer): Payment
{
    return app(RecordPayment::class)->handle($stay, $qui, $cents, $comment);
}

/** Fait tourner la tâche de nuit à une date. */
function nuitDu(string $date): void
{
    travelTo("{$date} 00:30:00 UTC");
    artisan('hotel:factures')->assertSuccessful();
}

/** Informations fictives de l'hôtel : sans elles, aucun PDF n'est produit. */
function etablissementFictif(): void
{
    Establishment::current()->update(['legal_name' => 'Société Fictive', 'name' => 'Hôtel Fictif', 'iban' => 'FR76 3000 6000 0112 3456 7890 189', 'address' => '1 rue du Test, 75000 Paris', 'siret' => '12345678900011', 'vat_notice' => 'Mention TVA fictive', 'signatory_name' => 'Camille Fictif', 'signatory_title' => 'gérant']);
}

/** @return array<string, string> Périodes des factures de loyer valables : début => fin */
function periodes(Stay $stay): array
{
    return $stay->invoices()->valid()->where('kind', InvoiceKind::Rent)->get()
        ->mapWithKeys(fn (Invoice $facture): array => [$facture->period_start->toDateString() => $facture->period_end->toDateString()])->all();
}
