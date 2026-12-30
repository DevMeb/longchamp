<?php

use App\Alerts\Models\Alert;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\DecideOverpayment;
use App\Hotel\Actions\PlanDeparture;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Plan de tests (hotel-social-tests.md), n° 23, 44 et 45.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    actingAs(User::factory()->patron()->create());
});

/** @return list<string> Types des alertes pas encore lues, après la nuit du jour donné */
function alertesDu(string $date): array
{
    nuitDu($date);
    artisan('hotel:alertes')->assertSuccessful();

    return array_values(Alert::query()->whereNull('read_at')->orderBy('type')->pluck('type')->map(strval(...))->all());
}

it('[44, 45] signale un loyer pas payé le lendemain de l’échéance, une seule fois', function () {
    $stay = entrer();
    expect(alertesDu('2027-02-12'))->toBe([])
        ->and(alertesDu('2027-02-13'))->toBe(['hotel.loyer_en_retard'])
        ->and(alertesDu('2027-02-14'))->toBe(['hotel.loyer_en_retard'])
        ->and(Alert::count())->toBe(1)
        ->and(Alert::sole()->data['detail'])->toContain('450')
        ->and(Alert::sole()->data['lien'])->toBe("/hotel/encaisser?locataire={$stay->id}");
});

it('éteint l’alerte dès que le loyer est encaissé, et la refait si le paiement est annulé', function () {
    $stay = entrer();
    alertesDu('2027-02-13');
    $paiement = payer($stay, 45_000);
    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('alertes', 0));

    app(CancelPayment::class)->handle($paiement);
    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('alertes', 1));
    expect(Alert::count())->toBe(2);
});

it('[23, 45] signale la CAF en retard après le 10, une seule fois, sans accuser le locataire', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    travelTo('2027-03-01 09:00:00 UTC');
    payer($stay, 17_000, PayerKind::Caf);
    payer($stay, 28_000);
    nuitDu('2027-03-08');
    payer($stay, 28_000);

    expect(alertesDu('2027-04-10'))->toBe([])
        ->and(alertesDu('2027-04-11'))->toBe(['hotel.caf_en_retard'])
        ->and(alertesDu('2027-04-12'))->toContain('hotel.caf_en_retard')
        ->and(Alert::where('type', 'hotel.caf_en_retard')->count())->toBe(1);
});

it('[23] n’accuse jamais un locataire qui a payé ses parts, même si elles sont allées sur les mois d’avant', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-08');
    payer($stay, 25_000);
    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 20_000, PayerKind::Caf); // pour février ; ensuite, plus rien de la CAF
    nuitDu('2027-03-08');
    payer($stay, 25_000);
    nuitDu('2027-04-08');
    payer($stay, 25_000);

    expect(alertesDu('2027-04-13'))->toBe(['hotel.caf_en_retard']);
    nuitDu('2027-05-08');
    payer($stay, 25_000); // mars est maintenant soldé par ses seules parts
    expect(array_unique(alertesDu('2027-05-13')))->toBe(['hotel.caf_en_retard']);

    // Il ne paie pas sa part de juin : cette fois, l'alerte est pour lui, de sa part seulement
    expect(alertesDu('2027-06-13'))->toContain('hotel.loyer_en_retard')
        ->and(Alert::where('type', 'hotel.loyer_en_retard')->sole()->data['detail'])->toStartWith('250');
});

it('[44] signale un départ prévu la veille', function () {
    $stay = entrer();
    app(PlanDeparture::class)->handle($stay, jour('2027-01-20'));

    expect(alertesDu('2027-01-18'))->toBe([])
        ->and(alertesDu('2027-01-19'))->toBe(['hotel.depart_prevu'])
        ->and(alertesDu('2027-01-20'))->toBe(['hotel.depart_prevu'])
        ->and(Alert::count())->toBe(1);
});

it('rappelle une caution à régler jusqu’à ce qu’elle le soit', function () {
    $stay = entrer(etatDesLieux: false);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);
    expect(alertesDu('2027-01-13'))->toBe(['hotel.caution']);

    post("/hotel/locataires/{$stay->id}/caution", ['caution' => 'returned', 'comment' => 'cash']);
    expect(alertesDu('2027-01-14'))->toBe([]);
});

it('signale l’argent à rendre à un locataire parti, puis efface l’alerte finie après 6 mois', function () {
    $stay = entrer(etatDesLieux: false);
    payer($stay, 5_000);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::Returned, PaymentMethod::Cash);
    expect(alertesDu('2027-01-13'))->toBe(['hotel.argent_a_rendre']);

    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 5_000);
    expect(alertesDu('2027-01-14'))->toBe([])->and(Alert::count())->toBe(1);
    alertesDu('2027-07-20');
    expect(Alert::count())->toBe(0);
});

it('ouvre une alerte, la marque lue, et les marque toutes lues', function () {
    $stay = entrer();
    entrer();
    alertesDu('2027-02-13');
    $alerte = Alert::all()->first(fn (Alert $alerte): bool => str_ends_with($alerte->data['lien'], "={$stay->id}")) ?? throw new LogicException;

    get('/hotel/alertes')->assertInertia(fn (Assert $page) => $page->component('Hotel/Alertes')->has('alertes', 2)->where('alertes.0.lue', false));
    post("/hotel/alertes/{$alerte->id}/ouvrir")->assertRedirect("/hotel/encaisser?locataire={$stay->id}");
    expect(Alert::whereNull('read_at')->count())->toBe(1);

    post('/hotel/alertes/lues')->assertRedirect('/hotel/alertes');
    // Lue ne veut pas dire finie : elle ne revient pas comme nouvelle
    expect(alertesDu('2027-02-14'))->toBe([]);
});

it('ne montre à chacun que ses alertes, et n’en crée pas pour un compte sans accès', function () {
    entrer();
    $sansAcces = User::factory()->create();
    $autre = User::factory()->patron()->create();
    alertesDu('2027-02-13');

    expect(Alert::count())->toBe(2)->and(Alert::where('notifiable_id', $sansAcces->id)->count())->toBe(0);
    $sienne = Alert::where('notifiable_id', $autre->id)->sole();
    post("/hotel/alertes/{$sienne->id}/ouvrir")->assertNotFound();
    post('/hotel/alertes/lues');
    expect($sienne->refresh()->read_at)->toBeNull();
});
