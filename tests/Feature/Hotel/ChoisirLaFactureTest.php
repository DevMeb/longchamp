<?php

use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : le tuteur paie un mois précis. Janvier payé à l'entrée ; février et mars dus, 450 € chacun.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

/** @return array{Stay, Invoice, Invoice} séjour, février, mars */
function deuxFactures(CafStatus $caf = CafStatus::None): array
{
    $stay = entrer(caf: $caf);
    nuitDu('2027-02-07');
    nuitDu('2027-03-07');
    travelTo('2027-03-12 09:00:00 UTC');
    [, $fevrier, $mars] = $stay->invoices()->get()->all();

    return [$stay, $fevrier, $mars];
}

/**
 * @param  array<string, mixed>  $change
 * @return TestResponse<Response>
 */
function encaisserSur(Stay $stay, ?Invoice $facture, string $montant, array $change = []): TestResponse
{
    return post("/hotel/locataires/{$stay->id}/paiements", ['qui' => 'tenant', 'montant' => $montant, 'comment' => 'cash', 'facture' => $facture?->id, 'cle' => fake()->uuid(), ...$change]);
}

/** @return list<int> Reste de chaque facture */
function resteDe(Invoice ...$factures): array
{
    return array_values(array_map(fn (Invoice $facture): int => Invoice::with(Invoice::POUR_CALCULS)->findOrFail($facture->id)->remaining(), $factures));
}

it('paie la facture choisie, et laisse l’ancienne à payer', function () {
    [$stay, $fevrier, $mars] = deuxFactures();
    get("/hotel/encaisser?locataire={$stay->id}&facture={$mars->id}")->assertInertia(fn (Assert $page) => $page->where('facture', $mars->id)
        ->has('locataires.0.factures', 2)->where('locataires.0.factures.0.titre', 'Février 2027')->where('locataires.0.factures.1.a_payer_cents', 45_000));

    encaisserSur($stay, $mars, '450')->assertSessionHasNoErrors();

    expect(resteDe($fevrier, $mars))->toBe([45_000, 0])
        ->and($mars->refresh()->print_data['payee_le'] ?? null)->toBe('12 mars 2027')
        ->and($fevrier->refresh()->print_data['payee_le'] ?? null)->toBeNull()
        ->and(Payment::latest('id')->firstOrFail()->print_data['factures'][0]['numero'] ?? null)->toBe($mars->number);
});

it('met le surplus sur la plus ancienne, puis en avance', function (string $montant, array $attendu, int $avance) {
    [$stay, $fevrier, $mars] = deuxFactures();
    encaisserSur($stay, $mars, $montant)->assertSessionHasNoErrors();

    expect(resteDe($fevrier, $mars))->toBe($attendu)->and($stay->refresh()->credit())->toBe($avance);
})->with(['moins' => ['200', [45_000, 25_000], 0], 'plus' => ['600', [30_000, 0], 0], 'trop' => ['1000', [0, 0], 10_000]]);

it('garde la plus ancienne d’abord quand rien n’est choisi', function () {
    [$stay, $fevrier, $mars] = deuxFactures();
    encaisserSur($stay, null, '450')->assertSessionHasNoErrors();

    expect(resteDe($fevrier, $mars))->toBe([0, 45_000]);
});

it('refuse une facture payée, annulée ou d’un autre locataire, sans rien encaisser', function () {
    [$stay, $fevrier, $mars] = deuxFactures();
    $avant = Payment::count();

    encaisserSur($stay, $stay->invoices()->firstOrFail(), '450')->assertSessionHas('error');
    app(CancelInvoice::class)->handle($mars, 'Essai');
    encaisserSur($stay, $mars, '450')->assertSessionHas('error');
    $autre = entrer();
    encaisserSur($autre, $fevrier, '450')->assertSessionHasErrors('facture');

    expect(Payment::count())->toBe($avant + 1)->and(resteDe($fevrier))->toBe([45_000]);
});

it('ignore ce choix pour la CAF', function () {
    [$stay, $fevrier, $mars] = deuxFactures(CafStatus::PaidToHotel);
    encaisserSur($stay, $mars, '280', ['qui' => 'caf'])->assertSessionHasNoErrors();

    expect(resteDe($fevrier, $mars))->toBe([17_000, 45_000])->and(Payment::latest('id')->firstOrFail()->payer_kind)->toBe(PayerKind::Caf);
});
