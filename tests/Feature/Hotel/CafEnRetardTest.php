<?php

use App\Alerts\Models\Alert;
use App\Hotel\Actions\ChangeCafStatus;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Actions\RecordPayment;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\Standing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Audit métier du 16/12/2026, § 2.2, 2.3, 3.2, 3.3, 3.5 : ne jamais faire porter au locataire un retard de la CAF.
// Loyer 450 €, CAF 280 €, part du locataire 170 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    actingAs(User::factory()->patron()->create());
});

/** Arrivée le 12 janvier, parts payées chaque mois ; la CAF a versé pour février, puis plus rien. */
function cafEnRetard(string $jusquau): Stay
{
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    payer($stay, 17_000);
    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    foreach (['2027-03-08', '2027-04-08', '2027-05-08'] as $nuit) {
        if ($nuit <= $jusquau) {
            nuitDu($nuit);
            payer($stay, 17_000);
        }
    }
    travelTo("{$jusquau} 09:00:00 UTC");

    return $stay;
}

/** @return array{locataire: int, caf: int, caf_retard: int} */
function situation(Stay $stay): array
{
    $etat = Standing::of(Stay::with(Standing::RELATIONS)->findOrFail($stay->id));

    return ['locataire' => $etat->fromTenant(), 'caf' => $etat->fromCaf, 'caf_retard' => $etat->cafLate];
}

/** @return list<string> */
function alertesEnCours(): array
{
    app(GenerateAlerts::class)->handle();

    return array_values(Alert::query()->whereNull('read_at')->orderBy('type')->pluck('type')->map(strval(...))->all());
}

it('ne propose jamais au locataire de payer la part que la CAF n’a pas versée', function () {
    $stay = cafEnRetard('2027-04-12');

    expect(situation($stay))->toBe(['locataire' => 0, 'caf' => 28_000, 'caf_retard' => 28_000]);
    get("/hotel/encaisser?locataire={$stay->id}")->assertInertia(fn (Assert $page) => $page
        ->where('locataires.0.a_payer_cents', 0)->where('locataires.0.caf_retard_cents', 28_000));
    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('en_retard.0.retard_cents', 0)->where('en_retard.0.caf_retard_cents', 28_000));
});

it('garde l’attente du mois suivant quand un versement en retard est noté le mois d’après', function () {
    $stay = cafEnRetard('2027-05-02');
    payer($stay, 28_000, PayerKind::Caf); // celui de mars

    expect(situation($stay))->toBe(['locataire' => 0, 'caf' => 28_000, 'caf_retard' => 0])
        ->and(alertesEnCours())->toBe([]);

    travelTo('2027-05-11 09:00:00 UTC');
    expect(alertesEnCours())->toBe(['hotel.caf_en_retard'])
        ->and(Alert::whereNull('read_at')->sole()->data['detail'])->toContain('avril');
});

it('solde plusieurs mois avec un rappel, sans en faire le montant d’habitude', function () {
    $stay = cafEnRetard('2027-05-09');
    payer($stay, 56_000, PayerKind::Caf); // mars et avril

    expect($stay->refresh()->usualCafAmount())->toBe(28_000)
        ->and(situation($stay))->toBe(['locataire' => 0, 'caf' => 28_000, 'caf_retard' => 0]);
});

it('ne prend pas un premier rappel, plus gros que le loyer, pour le montant d’un mois', function () {
    $stay = entrer(caf: CafStatus::Pending);
    nuitDu('2027-03-08');
    payer($stay, 84_000, PayerKind::Caf);
    app(ChangeCafStatus::class)->handle($stay, CafStatus::PaidToHotel, jour('2027-04-12'));

    expect($stay->refresh()->usualCafAmount())->toBeNull();
});

it('attend un seul versement par mois quand une reprise et une facture tombent le même mois', function () {
    travelTo('2026-12-26 09:00:00 UTC');
    $stay = app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 28, CafStatus::PaidToHotel, openingBalanceCents: 28_000, usualCafCents: 28_000, openingCafDueCents: 28_000);
    payer($stay, 17_000); // sa part de la facture du 28
    expect(situation($stay))->toBe(['locataire' => 0, 'caf' => 56_000, 'caf_retard' => 0]);

    travelTo('2027-01-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    travelTo('2027-01-11 09:00:00 UTC');
    expect(situation($stay))->toBe(['locataire' => 0, 'caf' => 28_000, 'caf_retard' => 0]);
});

it('note la date où l’argent est vraiment arrivé', function () {
    $stay = cafEnRetard('2027-04-12');
    $envoi = fn (string $date) => post("/hotel/locataires/{$stay->id}/paiements", ['qui' => 'caf', 'montant' => '280', 'date' => $date, 'cle' => fake()->uuid()]);

    $envoi('2027-04-06')->assertSessionHasNoErrors();
    expect(Payment::latest('id')->firstOrFail()->received_on->toDateString())->toBe('2027-04-06');
    $envoi('2027-04-13')->assertSessionHasErrors('date');
    $envoi('2020-01-01')->assertSessionHasErrors('date');
});

it('continue d’attendre la CAF après un départ, et ne dit pas de rendre son argent au locataire', function () {
    $stay = cafEnRetard('2027-04-15');
    get("/hotel/locataires/{$stay->id}/sortir")->assertInertia(fn (Assert $page) => $page
        ->where('apercu.doit_cents', 0)->where('apercu.caf_retard_cents', 28_000));
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);
    expect(alertesEnCours())->toContain('hotel.caf_en_retard');

    payer($stay, 28_000, PayerKind::Caf); // mars
    payer($stay, 28_000, PayerKind::Caf); // avril
    payer($stay, 28_000, PayerKind::Caf); // en trop
    expect(alertesEnCours())->toBe(['hotel.argent_a_rendre', 'hotel.caution', 'hotel.etat_des_lieux'])
        ->and(Alert::where('type', 'hotel.argent_a_rendre')->sole()->data['detail'])->toContain('CAF : à vérifier');
});

it('peut garder la caution pour ce que la CAF n’a pas versé, si le patron le choisit', function () {
    $stay = cafEnRetard('2027-04-15');
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::KeptForDebt, PaymentMethod::Cash);

    expect($stay->refresh()->deposit?->kept_cents)->toBe(28_000)->and($stay->deposit?->returned_cents)->toBe(2_000);
});

it('met à jour le montant d’une alerte après un paiement partiel, sans la remettre à neuf', function () {
    $stay = entrer();
    nuitDu('2027-02-13');
    alertesEnCours();
    payer($stay, 20_000);
    alertesEnCours();

    expect(Alert::count())->toBe(1)->and(Alert::sole()->data['detail'])->toStartWith('250');
});

it('ne cache jamais la dette propre d’un locataire repris, mois après mois', function (string $reprise, int $doit, int $dontCaf, array $attendu) {
    travelTo("{$reprise} 09:00:00 UTC");
    $stay = app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::PaidToHotel, openingBalanceCents: $doit, usualCafCents: 28_000, openingCafDueCents: $dontCaf);
    if ($reprise === '2026-12-03') {
        travelTo('2026-12-05 09:00:00 UTC');
        payer($stay, 28_000, PayerKind::Caf); // celui de novembre
        nuitDu('2026-12-16');
    }

    $suivi = [];
    foreach (['2027-01', '2027-02', '2027-03'] as $mois) {
        travelTo("{$mois}-05 09:00:00 UTC");
        payer($stay, 28_000, PayerKind::Caf);
        nuitDu("{$mois}-16");
        $suivi[] = situation($stay)['locataire'];
        expect(situation($stay)['caf'])->toBe(28_000)->and(situation($stay)['caf_retard'])->toBe(0);
        payer($stay, 17_000);
    }
    expect($suivi)->toBe($attendu);
})->with([
    // Doit 170 € de sa poche, et sa part de décembre : 340 € de retard permanent, plus sa part du mois
    'reprise le 17, rien de la CAF dans la dette' => ['2026-12-17', 17_000, 0, [51_000, 51_000, 51_000]],
    'reprise le 3, la CAF de novembre dans la dette' => ['2026-12-03', 28_000, 28_000, [34_000, 34_000, 34_000]],
]);

it('reconnaît une hausse de l’APL, qui n’est pas un rappel', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 10_000, PayerKind::Caf);
    nuitDu('2027-03-08');
    nuitDu('2027-04-08');
    travelTo('2027-05-02 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf); // mars seulement

    expect($stay->refresh()->usualCafAmount())->toBe(28_000)->and(situation($stay)['caf'])->toBe(28_000);
});

it('dit de rendre au locataire la caution qui avait payé à la place de la CAF', function () {
    $stay = cafEnRetard('2027-05-01');
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::KeptForDebt, PaymentMethod::Cash);
    foreach ([1, 2] as $fois) {
        payer($stay, 28_000, PayerKind::Caf);
    }
    alertesEnCours();

    expect(Alert::where('type', 'hotel.argent_a_rendre')->sole()->data['detail'])->toContain('sa caution avait servi');
});

it('refuse un paiement daté d’avant l’arrivée', function () {
    $stay = entrer();

    expect(fn () => app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 1_000, PaymentMethod::Cash, jour('2027-01-11')))->toThrow(HotelRuleException::class, 'avant son arrivée');
});
