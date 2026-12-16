<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CancelDepositSettlement;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\DecideOverpayment;
use App\Hotel\Actions\PlanDeparture;
use App\Hotel\Actions\ReopenStay;
use App\Hotel\Actions\SettleDeposit;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Plan de tests (hotel-social-tests.md), section F (27 à 29) et journal (43).

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function sortir(Stay $stay, string $date, ?DepositSettlement $caution = DepositSettlement::Returned, int $gardee = 0, ?string $motif = null, ?bool $rembourser = null): Stay
{
    app(CheckOut::class)->handle($stay, jour($date), $caution, PaymentMethod::Cash, $gardee, $motif, $rembourser);

    return $stay->refresh();
}

it('[27] annule les factures à venir pas payées, garde la période entamée', function () {
    $stay = entrer();
    nuitDu('2027-03-07'); // février (due) et mars (à venir)
    sortir($stay, '2027-03-07', null);

    expect(array_keys(periodes($stay)))->toBe(['2027-01-12', '2027-02-12'])
        ->and($stay->invoices->last()?->cancel_reason)->toBe(CheckOut::MOTIF)
        ->and($stay->balance())->toBe(45_000);
});

it('[27] ne touche pas à un mois payé d’avance sans la décision du patron', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 45_000);

    expect(fn () => sortir($stay, '2027-02-07'))->toThrow(HotelRuleException::class, 'déjà payé')
        ->and($stay->refresh()->status)->toBe(StayStatus::Active);

    sortir($stay, '2027-02-07', rembourser: false);
    expect(periodes($stay))->toHaveCount(2)->and(Refund::where('reason', Refund::MOIS_PAYE_D_AVANCE)->count())->toBe(0);
});

it('[27] rembourse le mois payé d’avance si le patron le choisit', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 45_000);
    sortir($stay, '2027-02-07', rembourser: true);

    expect(periodes($stay))->toHaveCount(1)
        ->and(Refund::where('reason', Refund::MOIS_PAYE_D_AVANCE)->sole()->amount_cents)->toBe(45_000)
        ->and($stay->credit())->toBe(0)->and($stay->balance())->toBe(0);
});

it('rend l’argent d’un mois à venir payé en partie : il devient un trop-perçu', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 10_000);
    sortir($stay, '2027-02-07');

    expect($stay->balance())->toBe(0)->and($stay->undecidedCredit())->toBe(10_000);
});

it('garde dû le mois d’arrivée, même pour un départ le jour même', function () {
    $stay = entrer();
    sortir($stay, '2027-01-12');

    expect(periodes($stay))->toHaveCount(1)->and($stay->credit())->toBe(0);
});

it('[28] rend toute la caution, sans toucher au solde', function () {
    $stay = entrer();
    sortir($stay, '2027-01-12');

    expect($stay->deposit?->returned_cents)->toBe(30_000)->and($stay->deposit?->kept_cents)->toBe(0)
        ->and(Refund::sole()->reason)->toBe(Refund::CAUTION)
        ->and($stay->balance())->toBe(0)->and($stay->credit())->toBe(0);
});

it('[28] garde la caution pour la dette : le solde baisse, le reste est rendu', function (int $paye, int $gardee, int $rendue, int $solde) {
    $stay = entrer();
    nuitDu('2027-02-07');
    if ($paye > 0) {
        payer($stay, $paye);
    }
    travelTo('2027-02-20 09:00:00 UTC');
    sortir($stay, '2027-02-20', DepositSettlement::KeptForDebt);

    expect($stay->deposit?->kept_cents)->toBe($gardee)->and($stay->deposit?->returned_cents)->toBe($rendue)
        ->and($stay->balance())->toBe($solde)
        ->and(Payment::where('payer_kind', PayerKind::Deposit)->sole()->amount_cents)->toBe($gardee);
})->with([
    'dette plus grande que la caution' => [0, 30_000, 0, 15_000],
    'dette plus petite que la caution' => [25_000, 20_000, 10_000, 0],
]);

it('[28] garde une partie pour des dégâts, avec un motif, sans payer la dette', function () {
    $stay = entrer();
    expect(fn () => sortir($stay, '2027-01-12', DepositSettlement::PartiallyKept, 5_000))->toThrow(HotelRuleException::class, 'pourquoi')
        ->and(fn () => sortir($stay, '2027-01-12', DepositSettlement::PartiallyKept, 30_001, 'Porte'))->toThrow(HotelRuleException::class)
        ->and(fn () => sortir($stay, '2027-01-12', DepositSettlement::KeptForDebt))->toThrow(HotelRuleException::class, 'ne doit rien')
        ->and($stay->refresh()->status)->toBe(StayStatus::Active);

    sortir($stay, '2027-01-12', DepositSettlement::PartiallyKept, 5_000, 'Porte cassée');
    expect($stay->deposit?->returned_cents)->toBe(25_000)->and($stay->deposit?->kept_reason)->toBe('Porte cassée')
        ->and(Payment::where('payer_kind', PayerKind::Deposit)->count())->toBe(0);
});

it('ne règle la caution qu’une fois, même après le départ', function () {
    $stay = entrer();
    sortir($stay, '2027-01-12', null);
    $adresse = "/hotel/locataires/{$stay->id}/caution";

    post($adresse, ['caution' => 'returned', 'comment' => 'transfer'])->assertSessionHas('success');
    post($adresse, ['caution' => 'returned', 'comment' => 'transfer'])->assertSessionHas('error');
    expect(Refund::sole()->method)->toBe(PaymentMethod::Transfer);
});

it('n’annule l’argent de la caution que par le règlement de la caution', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    travelTo('2027-02-20 09:00:00 UTC');
    sortir($stay, '2027-02-20', DepositSettlement::KeptForDebt);
    $paiement = Payment::where('payer_kind', PayerKind::Deposit)->sole();
    expect(fn () => app(CancelPayment::class)->handle($paiement))->toThrow(HotelRuleException::class, 'caution');

    app(CancelDepositSettlement::class)->handle($stay);
    expect($stay->refresh()->balance())->toBe(45_000)->and($stay->deposit?->settlement)->toBeNull();

    app(SettleDeposit::class)->handle($stay, DepositSettlement::KeptForDebt, PaymentMethod::Cash);
    expect($stay->refresh()->balance())->toBe(15_000);
});

it('[29] libère la chambre à la date de sortie, et garde son historique', function () {
    $stay = entrer();
    $room = $stay->currentOccupation->room ?? throw new LogicException;
    travelTo('2027-01-25 09:00:00 UTC');
    sortir($stay, '2027-01-20');

    expect($stay->end_date?->toDateString())->toBe('2027-01-20')->and($stay->currentOccupation)->toBeNull();
    // Le suivant peut arriver le jour du départ
    expect(entrer(room: $room, arrivee: '2027-01-20')->status)->toBe(StayStatus::Active);
});

it('refuse une sortie future, avant l’arrivée, ou en double', function () {
    $stay = entrer();
    expect(fn () => sortir($stay, '2027-01-13'))->toThrow(HotelRuleException::class, 'jour du départ')
        ->and(fn () => sortir($stay, '2027-01-11'))->toThrow(HotelRuleException::class, 'avant son arrivée');

    sortir($stay, '2027-01-12');
    expect(fn () => sortir($stay, '2027-01-12'))->toThrow(HotelRuleException::class, 'déjà parti');
});

it('note un départ futur sans rien changer, et ne facture plus après', function () {
    $stay = entrer();
    post("/hotel/locataires/{$stay->id}/sortir", ['date' => '2027-02-10', 'comment' => 'cash'])->assertSessionHas('success');

    expect($stay->refresh()->status)->toBe(StayStatus::Active)->and($stay->currentOccupation)->not->toBeNull();
    nuitDu('2027-02-08');
    expect(periodes($stay))->toHaveCount(1);

    // La date passe sans sortie : la facturation reprend
    nuitDu('2027-02-11');
    expect(periodes($stay->refresh()))->toHaveCount(2);
});

it('annule un départ prévu', function () {
    $stay = entrer();
    app(PlanDeparture::class)->handle($stay, jour('2027-02-10'));
    post("/hotel/locataires/{$stay->id}/depart/annuler")->assertSessionHas('success');
    nuitDu('2027-02-08');

    expect($stay->refresh()->planned_end_date)->toBeNull()->and(periodes($stay))->toHaveCount(2);
});

it('annule une sortie : chambre, factures, caution et remboursement reviennent', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 45_000);
    $avant = [$stay->refresh()->balance(), $stay->credit(), periodes($stay)];
    sortir($stay, '2027-02-07', rembourser: true);

    app(ReopenStay::class)->handle($stay);
    $stay = Stay::findOrFail($stay->id);
    expect([$stay->balance(), $stay->credit(), periodes($stay)])->toBe($avant)
        ->and($stay->status)->toBe(StayStatus::Active)->and($stay->currentOccupation)->not->toBeNull()
        ->and($stay->deposit?->settlement)->toBeNull()
        ->and(Refund::whereNull('cancelled_at')->count())->toBe(0);
});

it('n’annule pas une sortie si la chambre est relouée', function () {
    $stay = entrer();
    $room = $stay->currentOccupation?->room;
    sortir($stay, '2027-01-12');
    entrer(room: $room);

    expect(fn () => app(ReopenStay::class)->handle($stay))->toThrow(HotelRuleException::class, 'relouée')
        ->and($stay->refresh()->status)->toBe(StayStatus::Ended);
});

it('ne rend jamais deux fois la caution : facture annulée, argent rendu, puis caution rouverte', function (Closure $rouvrir) {
    $stay = entrer();
    nuitDu('2027-02-07');
    travelTo('2027-02-20 09:00:00 UTC');
    sortir($stay, '2027-02-20', DepositSettlement::KeptForDebt);
    app(CancelInvoice::class)->handle($stay->invoices->last() ?? throw new LogicException, 'Erreur');
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 30_000);

    expect(fn () => $rouvrir($stay))->toThrow(HotelRuleException::class, 'rendue')
        ->and($stay->refresh()->status)->toBe(StayStatus::Ended)
        ->and($stay->deposit?->settlement)->toBe(DepositSettlement::KeptForDebt);
})->with([
    'caution rouverte' => [fn (Stay $stay) => app(CancelDepositSettlement::class)->handle($stay)],
    'sortie annulée' => [fn (Stay $stay) => app(ReopenStay::class)->handle($stay)],
]);

it('refait la dernière facture après deux sorties annulées, avec son argent', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    sortir($stay, '2027-02-07', null);
    app(ReopenStay::class)->handle($stay);
    payer($stay, 45_000);
    sortir($stay, '2027-02-07', null, rembourser: true);
    app(ReopenStay::class)->handle($stay);

    $stay = Stay::findOrFail($stay->id);
    expect($stay->balance())->toBe(0)->and($stay->credit())->toBe(0)->and(periodes($stay))->toHaveCount(2);
});

it('n’annule plus une sortie de plus de 30 jours', function () {
    $stay = entrer();
    sortir($stay, '2027-01-12');
    travelTo('2027-02-11 09:00:00 UTC');
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.sortie_annulable', true));

    travelTo('2027-02-12 09:00:00 UTC');
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.sortie_annulable', false));
    expect(fn () => app(ReopenStay::class)->handle($stay))->toThrow(HotelRuleException::class, '30 jours');
});

it('annonce à la sortie l’avance qui reste à rendre', function () {
    $stay = entrer();
    payer($stay, 20_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 20_000);

    get("/hotel/locataires/{$stay->id}/sortir")->assertInertia(fn (Assert $page) => $page->where('apercu.a_rendre_cents', 20_000));
    sortir($stay, '2027-01-12');
    get("/hotel/locataires/{$stay->id}/sortir/termine")->assertInertia(fn (Assert $page) => $page->where('a_rendre_cents', 20_000));
    expect($stay->undecidedCredit())->toBe(20_000);
});

it('montre avant de valider exactement ce que fera la sortie', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-03-07');
    travelTo('2027-03-07 09:00:00 UTC');
    $numero = $stay->invoices()->reorder('id', 'desc')->firstOrFail()->number;

    get("/hotel/locataires/{$stay->id}/sortir")->assertInertia(fn (Assert $page) => $page->component('Hotel/Sortir')
        ->where('caution_cents', 30_000)->where('apercu.doit_cents', 45_000)->where('apercu.annulees', [$numero]));
    expect(periodes($stay))->toHaveCount(3);

    get("/hotel/locataires/{$stay->id}/sortir?date=2027-99-99")->assertOk();
    post("/hotel/locataires/{$stay->id}/sortir", ['date' => '2027-03-07', 'caution' => 'kept_for_debt', 'comment' => 'cash'])->assertRedirect("/hotel/locataires/{$stay->id}/sortir/termine");
    expect($stay->refresh()->balance())->toBe(15_000);
    get("/hotel/locataires/{$stay->id}/sortir/termine")->assertInertia(fn (Assert $page) => $page->component('Hotel/SortirTermine')->where('caution.gardee_cents', 30_000));
    get("/hotel/locataires/{$stay->id}/sortir")->assertNotFound();
});

it('valide le formulaire de sortie', function () {
    $stay = entrer();
    $adresse = "/hotel/locataires/{$stay->id}/sortir";
    post($adresse, [])->assertSessionHasErrors(['date', 'comment']);
    post($adresse, ['date' => '2027-01-12', 'caution' => 'partially_kept', 'comment' => 'cash'])->assertSessionHasErrors(['gardee', 'motif']);
    post("/hotel/locataires/{$stay->id}/caution", ['caution' => 'returned', 'comment' => 'cash'])->assertNotFound();

    expect($stay->refresh()->status)->toBe(StayStatus::Active);
});

it('[43] trace la sortie et la caution, sans nom ni motif', function () {
    $stay = entrer();
    sortir($stay, '2027-01-12', DepositSettlement::PartiallyKept, 5_000, 'Porte cassée');
    app(ReopenStay::class)->handle($stay);

    $journal = ActivityEntry::all();
    expect($journal->pluck('action'))->toContain('hotel.sejour.sortie', 'hotel.caution.reglee', 'hotel.caution.reglement_annule', 'hotel.sejour.sortie_annulee')
        ->and(str_contains($journal->toJson(), 'Porte') || str_contains($journal->toJson(), $stay->person->last_name))->toBeFalse();
});
