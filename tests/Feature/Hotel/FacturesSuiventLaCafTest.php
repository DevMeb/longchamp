<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\Standing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;
use function Pest\Laravel\travelTo;

// Retour du patron du 30/12/2026 : montant CAF corrigé après l'émission, la facture gardait l'ancien. Loyer 760 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2026-12-29 10:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function reprisAvecCaf(int $doit = 0, int $dontCaf = 0, int $habituel = 35_100): Stay
{
    return app(ResumeStay::class)->handle(
        Room::factory()->create(), Person::factory()->create(), 1, 76_000, jour('2026-06-01'), 1,
        CafStatus::PaidToHotel, $doit, usualCafCents: $habituel, openingCafDueCents: $dontCaf,
    );
}

/**
 * @param  array<string, string>  $champs
 * @return TestResponse<Response>
 */
function enregistrerCaf(Stay $stay, array $champs): TestResponse
{
    return put("/hotel/locataires/{$stay->id}/caf", ['caf' => 'paid_to_hotel', 'montant' => '', 'solde_caf' => '', 'date' => '', ...$champs]);
}

/** @return array{mixed, mixed, mixed} version, part CAF, somme à payer */
function surLePdf(Invoice $facture): array
{
    $donnees = $facture->refresh()->print_data ?? [];

    return [$donnees['version'], $donnees['attendu_caf'], $donnees['a_payer']];
}

it('refait la facture déjà émise avec le nouveau montant, sans changer ni son numéro ni son total', function () {
    $stay = reprisAvecCaf();
    $facture = $stay->invoices()->sole();
    expect(surLePdf($facture))->toBe([1, "351,00\u{00A0}€", "409,00\u{00A0}€"]);

    enregistrerCaf($stay, ['montant' => '317'])
        ->assertSessionHas('success', "C’est noté. Facture {$facture->number} mise à jour : si vous l’avez déjà envoyée, renvoyez-la.");

    expect(surLePdf($facture))->toBe([2, "317,00\u{00A0}€", "443,00\u{00A0}€"])
        ->and($facture->total())->toBe(76_000)
        ->and($facture->documents()->orderBy('version')->pluck('number', 'version')->all())->toBe([1 => $facture->number, 2 => $facture->number])
        ->and(ActivityEntry::where('action', 'hotel.facture.reeditee')->count())->toBe(1);
    get("/hotel/factures/{$facture->id}")->assertInertia(fn (Assert $page) => $page->where('facture.version', 2));

    // Rien de nouveau : ni version, ni message
    enregistrerCaf($stay, ['montant' => '317'])->assertSessionHas('success', 'C’est noté.');
    expect(surLePdf($facture)[0])->toBe(2);
});

it('rattrape une facture restée à l’ancien montant quand le patron enregistre à nouveau l’écran', function () {
    $stay = reprisAvecCaf();
    $facture = $stay->invoices()->sole();
    $stay->update(['usual_caf_cents' => 31_700, 'usual_caf_set_at' => now()]);

    enregistrerCaf($stay, ['montant' => '317'])->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'mise à jour'));

    expect(surLePdf($facture))->toBe([2, "317,00\u{00A0}€", "443,00\u{00A0}€"]);
});

it('réclame tout au locataire quand la CAF ne paie plus l’hôtel', function () {
    $stay = reprisAvecCaf();
    $facture = $stay->invoices()->sole();

    enregistrerCaf($stay, ['caf' => 'none', 'date' => '2027-01-01'])->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Situation CAF enregistrée') && str_contains($message, $facture->number));

    expect(surLePdf($facture))->toBe([2, null, "760,00\u{00A0}€"]);
});

it('ne touche ni aux factures payées ou annulées, ni à celles d’un autre locataire', function () {
    $stay = reprisAvecCaf(doit: 10_000);
    [$payee, $annulee] = $stay->invoices()->get()->all();
    payer($stay, 10_000);
    app(CancelInvoice::class)->handle($annulee, 'Essai');
    $autre = reprisAvecCaf()->invoices()->sole();

    enregistrerCaf($stay, ['montant' => '317'])->assertSessionHas('success', 'C’est noté.');

    // Version 2 de la première : elle dit « payée »
    expect(array_map(fn (Invoice $facture): mixed => surLePdf($facture)[0], [$payee, $annulee, $autre]))->toBe([2, 1, 1]);
});

it('corrige la part de la CAF dans la dette d’avant l’appli, et les factures qui la rappellent', function () {
    $stay = reprisAvecCaf(doit: 43_200, dontCaf: 35_100);
    [$dette, $loyer] = $stay->invoices()->get()->all();
    expect(surLePdf($dette))->toBe([1, "351,00\u{00A0}€", "81,00\u{00A0}€"]);
    get("/hotel/locataires/{$stay->id}/caf")->assertInertia(fn (Assert $page) => $page->where('dette', ['total_cents' => 43_200, 'caf_cents' => 35_100]));

    enregistrerCaf($stay, ['montant' => '317', 'solde_caf' => '317'])
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, "Factures {$dette->number} et {$loyer->number} mises à jour"));

    // Dette 432 + loyer 760, dont deux versements de 317
    expect(surLePdf($dette))->toBe([2, "317,00\u{00A0}€", "115,00\u{00A0}€"])
        ->and(surLePdf($loyer))->toBe([2, "634,00\u{00A0}€", "558,00\u{00A0}€"]);
});

it('compte un seul versement attendu quand le montant d’un mois avait une faute de frappe', function () {
    $stay = reprisAvecCaf(doit: 43_200, dontCaf: 35_100, habituel: 3_510);
    enregistrerCaf($stay, ['montant' => '351', 'solde_caf' => '351']);

    travelTo('2027-01-05 10:00:00 UTC');
    payer($stay, 35_100, PayerKind::Caf);

    // Il ne reste à venir que le versement de janvier
    $etat = Standing::of(Stay::with(Standing::RELATIONS)->findOrFail($stay->id));
    expect($etat->fromCaf + $etat->cafLate)->toBe(35_100);
});

it('refuse une part plus grande que la dette, sans rien enregistrer', function () {
    $stay = reprisAvecCaf(doit: 43_200, dontCaf: 35_100);

    enregistrerCaf($stay, ['montant' => '317', 'solde_caf' => '433'])->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'ne peut pas dépasser'));

    expect($stay->fresh()?->usual_caf_cents)->toBeNull()->and($stay->fresh()?->opening_caf_due_cents)->toBe(35_100)
        ->and(surLePdf($stay->invoices()->firstOrFail())[0])->toBe(1);
});

it('ne propose plus de corriger cette part après un versement de la CAF, ou sans dette', function () {
    $sansDette = reprisAvecCaf();
    get("/hotel/locataires/{$sansDette->id}/caf")->assertInertia(fn (Assert $page) => $page->where('dette', null));

    $stay = reprisAvecCaf(doit: 43_200, dontCaf: 35_100);
    payer($stay, 31_700, PayerKind::Caf);
    get("/hotel/locataires/{$stay->id}/caf")->assertInertia(fn (Assert $page) => $page->where('dette', null));
    enregistrerCaf($stay, ['solde_caf' => '100'])->assertSessionHas('error');
    expect($stay->fresh()?->opening_caf_due_cents)->toBe(35_100);
});
