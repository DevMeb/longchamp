<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\ChangeCafStatus;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Stay;
use App\Hotel\Services\Standing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;
use function Pest\Laravel\travelTo;

// Retour du patron du 29/12/2026 : écrire le montant que la CAF verse d'habitude. Loyer 450 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    actingAs(User::factory()->patron()->create());
});

function ecrireMontantCaf(Stay $stay, string $montant, string $caf = 'paid_to_hotel'): void
{
    put("/hotel/locataires/{$stay->id}/caf", ['caf' => $caf, 'montant' => $montant, 'date' => ''])->assertSessionHasNoErrors()->assertSessionHas('success');
}

/** @return array{locataire: int, caf: int} */
function partsAttendues(Stay $stay): array
{
    $etat = Standing::of(Stay::with(Standing::RELATIONS)->findOrFail($stay->id));

    return ['locataire' => $etat->fromTenant(), 'caf' => $etat->fromCaf];
}

it('ne réclame plus la part de la CAF au locataire dès que le montant est écrit, avant tout versement', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    expect(partsAttendues($stay))->toBe(['locataire' => 45_000, 'caf' => 0]);

    ecrireMontantCaf($stay, '317');

    expect(partsAttendues($stay))->toBe(['locataire' => 13_300, 'caf' => 31_700])
        ->and($stay->payments()->where('payer_kind', PayerKind::Caf)->count())->toBe(0)
        ->and($stay->cafStatuses()->count())->toBe(1);
    get("/hotel/locataires/{$stay->id}/caf")->assertInertia(fn (Assert $page) => $page->where('caf_habituel_cents', 31_700));
});

it('laisse le dernier mot au montant le plus récent, écrit ou versé', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);

    // Le même jour, après le versement
    travelTo('2027-03-05 10:00:00 UTC');
    ecrireMontantCaf($stay, '317');
    expect($stay->fresh()?->usualCafAmount())->toBe(31_700);

    travelTo('2027-04-05 09:00:00 UTC');
    $versement = payer($stay, 30_000, PayerKind::Caf);
    expect($stay->fresh()?->usualCafAmount())->toBe(30_000);

    app(CancelPayment::class)->handle($versement);
    expect($stay->fresh()?->usualCafAmount())->toBe(31_700);
});

it('refuse un montant plus grand que le loyer, et n’enregistre alors rien', function () {
    $stay = entrer();

    put("/hotel/locataires/{$stay->id}/caf", ['caf' => 'paid_to_hotel', 'montant' => '900', 'date' => ''])
        ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'dépasse son loyer'));

    expect($stay->fresh()?->usual_caf_cents)->toBeNull()->and($stay->cafStatuses()->where('status', CafStatus::PaidToHotel)->count())->toBe(0);
    put("/hotel/locataires/{$stay->id}/caf", ['caf' => 'paid_to_hotel', 'montant' => 'beaucoup', 'date' => ''])->assertSessionHasErrors('montant');
});

it('garde le montant connu quand le champ est vide, et ne note au journal qu’un vrai changement', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    ecrireMontantCaf($stay, '317');
    ecrireMontantCaf($stay, '');
    ecrireMontantCaf($stay, '317');

    expect($stay->fresh()?->usualCafAmount())->toBe(31_700)
        ->and(ActivityEntry::where('action', 'hotel.sejour.caf_habituel')->count())->toBe(1);
});

it('annule une situation prévue plus tard quand le patron confirme l’actuelle', function () {
    $stay = entrer();
    app(ChangeCafStatus::class)->handle($stay, CafStatus::PaidToHotel, jour('2027-02-12'));

    ecrireMontantCaf($stay, '', 'none');

    expect($stay->fresh()?->cafStatusOn(jour('2027-03-01')))->toBe(CafStatus::None);
});
