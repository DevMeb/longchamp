<?php

use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\ChangeRent;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CorrectInvoice;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveDepositPdf;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Jobs\ArchiveReceiptPdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

// Plan de tests (hotel-social-tests.md), sections A, B et G. Le numéro du plan est entre crochets.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    // Les PDF ont leurs tests (DocumentsHotelTest) : les produire ici ralentirait tout
    Queue::fake([ArchiveInvoicePdf::class, ArchiveReceiptPdf::class, ArchiveDepositPdf::class]);
});

function reprendre(string $arrivee, int $jour, int $doit = 0, int $loyer = 45_000): Stay
{
    return app(ResumeStay::class)->handle(
        Room::factory()->create(), Person::factory()->create(),
        occupants: 1, rentCents: $loyer, startDate: jour($arrivee), billingDay: $jour,
        caf: CafStatus::None, openingBalanceCents: $doit,
    );
}

it('[1, 6] facture à l’arrivée, puis 5 jours avant chaque échéance, du 12 au 11', function () {
    $stay = entrer();
    expect(periodes($stay))->toBe(['2027-01-12' => '2027-02-11']);

    nuitDu('2027-02-06');
    expect(periodes($stay))->toHaveCount(1);

    nuitDu('2027-02-07');
    expect(periodes($stay))->toBe(['2027-01-12' => '2027-02-11', '2027-02-12' => '2027-03-11']);
    expect($stay->invoices()->reorder('id', 'desc')->first()?->due_date->toDateString())->toBe('2027-02-12');
});

it('[2] respecte un autre délai', function () {
    $stay = entrer();
    Establishment::current()->update(['invoice_lead_days' => 7]);

    nuitDu('2027-02-04');
    expect(periodes($stay))->toHaveCount(1);
    nuitDu('2027-02-05');
    expect(periodes($stay))->toHaveCount(2);
});

it('[3] prend le dernier jour du mois quand le jour n’existe pas, puis revient au jour habituel', function (string $arrivee, array $attendu) {
    travelTo("{$arrivee} 09:00:00 UTC");
    $stay = entrer();
    nuitDu('2027-04-26');

    expect(periodes($stay))->toBe($attendu);
})->with([
    'le 31' => ['2027-01-31', ['2027-01-31' => '2027-02-27', '2027-02-28' => '2027-03-30', '2027-03-31' => '2027-04-29', '2027-04-30' => '2027-05-30']],
    'le 29' => ['2027-01-29', ['2027-01-29' => '2027-02-27', '2027-02-28' => '2027-03-28', '2027-03-29' => '2027-04-28', '2027-04-29' => '2027-05-28']],
]);

it('[3] garde le 29 février une année bissextile', function () {
    travelTo('2028-01-31 09:00:00 UTC');
    $stay = entrer();
    nuitDu('2028-02-25');

    expect(periodes($stay))->toBe(['2028-01-31' => '2028-02-28', '2028-02-29' => '2028-03-30']);
});

it('[4] ne crée pas de doublon si la tâche tourne deux fois', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    nuitDu('2027-02-07');

    expect(Invoice::count())->toBe(2)->and(periodes($stay))->toHaveCount(2);
});

it('[5] rattrape les nuits manquées, même plusieurs mois', function () {
    $stay = entrer();
    nuitDu('2027-04-10');

    expect(array_keys(periodes($stay)))->toBe(['2027-01-12', '2027-02-12', '2027-03-12', '2027-04-12']);
});

it('rattrape aussi à l’ouverture de l’accueil, une seule fois par jour', function () {
    $stay = entrer();
    travelTo('2027-02-07 08:00:00 UTC');
    actingAs(User::factory()->patron()->create())->get('/hotel')->assertOk();
    expect(periodes($stay))->toHaveCount(2);

    // Une facture retirée à la main n'est pas recréée : l'accueil n'a pas relancé la création
    Invoice::where('number', '2027-0002')->sole()->lines()->delete();
    Invoice::where('number', '2027-0002')->delete();
    actingAs(User::sole())->get('/hotel')->assertOk();
    expect(Invoice::count())->toBe(1);
});

it('facture les autres séjours quand un séjour est en erreur, et signale l’échec', function () {
    $casse = entrer();
    $bon = entrer();
    $casse->rents()->delete();

    travelTo('2027-02-07 00:30:00 UTC');
    artisan('hotel:factures')->assertFailed();

    expect(periodes($casse))->toHaveCount(1)->and(periodes($bon))->toHaveCount(2);
});

it('[8] facture toujours le loyer entier, sans prorata', function () {
    travelTo('2027-01-31 09:00:00 UTC');
    $stay = entrer(45_050);
    nuitDu('2027-06-01');

    expect($stay->invoices->map->total()->unique()->all())->toBe([45_050]);
});

it('[8 bis] reprend un locataire avec ce qu’il doit, sans refacturer le passé', function () {
    travelTo('2026-12-26 09:00:00 UTC');
    $stay = reprendre('2024-03-12', jour: 12, doit: 20_000);

    expect($stay->balance())->toBe(20_000)
        ->and($stay->invoices()->sole()->kind)->toBe(InvoiceKind::OpeningBalance);

    nuitDu('2027-01-07');
    expect(periodes($stay))->toBe(['2027-01-12' => '2027-02-11'])
        ->and($stay->refresh()->balance())->toBe(65_000);
});

it('[8 bis] reprend un locataire qui paie le 1er : sa facture de janvier existe le 27 décembre', function () {
    travelTo('2026-12-26 09:00:00 UTC');
    $stay = reprendre('2025-06-01', jour: 1);
    expect(Invoice::count())->toBe(0);

    nuitDu('2026-12-27');
    expect(periodes($stay))->toBe(['2027-01-01' => '2027-01-31'])
        ->and(Invoice::sole()->number)->toBe('2027-0001');
});

it('[33] numérote sans trou, dans l’année du début de la période', function () {
    travelTo('2026-12-20 09:00:00 UTC');
    entrer();
    travelTo('2027-01-12 09:00:00 UTC');
    entrer();
    entrer();

    expect(Invoice::orderBy('id')->pluck('number')->all())->toBe(['2026-0001', '2027-0001', '2027-0002']);
});

it('[33] ne consomme pas de numéro quand l’entrée échoue', function () {
    $room = Room::factory()->create();
    entrer(room: $room);

    expect(fn () => entrer(room: $room))->toThrow(HotelRuleException::class);
    entrer();

    expect(Invoice::orderBy('id')->pluck('number')->all())->toBe(['2027-0001', '2027-0002']);
});

it('[34] annule une facture en gardant numéro, date et motif, et ne la recrée pas toute seule', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();

    app(CancelInvoice::class)->handle($facture, 'Erreur de saisie');
    nuitDu('2027-02-08');

    $facture->refresh();
    expect($facture->number)->toBe('2027-0002')
        ->and($facture->cancelled_at)->not->toBeNull()
        ->and($facture->cancel_reason)->toBe('Erreur de saisie')
        ->and(Invoice::count())->toBe(2)
        ->and($stay->refresh()->balance())->toBe(0);
});

it('refait une facture annulée par erreur, avec un nouveau numéro et l’argent déjà reçu', function () {
    $stay = entrer();
    $annulee = Invoice::sole();
    app(CancelInvoice::class)->handle($annulee, 'Mauvais bouton');
    expect($stay->refresh()->credit())->toBe(45_000);

    $refaite = app(RedoInvoice::class)->handle($annulee);

    expect($refaite->number)->toBe('2027-0002')
        ->and($refaite->period_start->toDateString())->toBe('2027-01-12')
        ->and($refaite->refresh()->total())->toBe(45_000)
        ->and($stay->refresh()->balance())->toBe(0)
        ->and($stay->credit())->toBe(0)
        ->and(fn () => app(RedoInvoice::class)->handle($annulee))->toThrow(HotelRuleException::class, 'déjà une autre facture');
});

it('refait une facture au loyer et à la chambre changés depuis son annulation', function () {
    $stay = entrer(room: Room::factory()->create(['number' => '4']));
    nuitDu('2027-02-07');
    $fevrier = $stay->invoices()->reorder('id', 'desc')->firstOrFail();
    app(CancelInvoice::class)->handle($fevrier, 'Erreur');
    travelTo('2027-02-08 09:00:00 UTC');
    app(ChangeRoom::class)->handle($stay, Room::factory()->create(['number' => '7']), 50_000);

    $refaite = app(RedoInvoice::class)->handle($fevrier);

    expect($refaite->lines()->sole()->only(['label', 'amount_cents']))->toBe(['label' => 'Loyer chambre 7 · du 12 février au 11 mars 2027', 'amount_cents' => 50_000]);
});

it('garde le nombre de personnes prévu quand on change de chambre', function () {
    $stay = entrer();
    app(ChangeRent::class)->handle($stay, 50_000, 2);
    app(ChangeRoom::class)->handle($stay, Room::factory()->create(), 52_000);

    $loyer = $stay->refresh()->rentOn(jour('2027-02-12'));
    expect($loyer?->occupants)->toBe(2)->and($loyer?->amount_cents)->toBe(52_000);
});

it('ne refait pas une facture qui n’est pas annulée', function () {
    entrer();

    expect(fn () => app(RedoInvoice::class)->handle(Invoice::sole()))->toThrow(HotelRuleException::class);
});

it('corrige le montant seulement tant que personne n’a payé', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();

    app(CorrectInvoice::class)->handle($facture, 40_000);
    expect($stay->refresh()->balance())->toBe(40_000);

    payer($stay, 1_000);
    expect(fn () => app(CorrectInvoice::class)->handle($facture, 30_000))->toThrow(HotelRuleException::class);
});

it('[9] garde le loyer de chaque locataire successif d’une chambre', function () {
    $room = Room::factory()->create(['number' => '13', 'price_single_cents' => 75_000]);
    $ancien = Stay::factory()->inRoom($room, 65_000, '2026-02-03', '2027-01-10')->create();
    $nouveau = entrer(75_000, $room);

    expect($ancien->rentOn(jour('2027-01-09'))?->amount_cents)->toBe(65_000)
        ->and($nouveau->invoices()->sole()->total())->toBe(75_000);
});

it('[10] applique un nouveau loyer à partir de la prochaine période seulement', function () {
    $stay = entrer();
    expect(app(ChangeRent::class)->handle($stay, 50_000, 2)->toDateString())->toBe('2027-02-12');
    nuitDu('2027-02-07');

    expect($stay->invoices->map->total()->all())->toBe([45_000, 50_000]);
});

it('[10] corrige la prochaine facture déjà faite si elle n’est pas payée, sinon attend la suivante', function (bool $payee, array $attendu) {
    $stay = entrer();
    nuitDu('2027-02-07');
    if ($payee) {
        payer($stay, 45_000);
    }

    app(ChangeRent::class)->handle($stay, 50_000, 1);
    nuitDu('2027-03-07');

    expect($stay->invoices->map->total()->all())->toBe($attendu);
})->with([
    'pas payée' => [false, [45_000, 50_000, 50_000]],
    'déjà payée' => [true, [45_000, 45_000, 50_000]],
]);

it('[11] change de chambre : prochaine facture au nom de la nouvelle, ancienne chambre libre, même jour de paiement', function () {
    $ancienne = Room::factory()->create(['number' => '4']);
    $nouvelle = Room::factory()->create(['number' => '7']);
    $stay = entrer(room: $ancienne);
    travelTo('2027-01-20 09:00:00 UTC');

    app(ChangeRoom::class)->handle($stay, $nouvelle, 38_000);
    nuitDu('2027-02-07');

    [$premiere, $seconde] = $stay->invoices()->with('lines')->get()->all();
    expect($premiere->lines->sole()->label)->toBe('Loyer chambre 4 · du 12 janvier au 11 février 2027')
        ->and($seconde->lines->sole()->label)->toBe('Loyer chambre 7 · du 12 février au 11 mars 2027')
        ->and($seconde->total())->toBe(38_000)
        ->and($ancienne->currentOccupation()->exists())->toBeFalse()
        ->and(entrer(room: $ancienne)->exists)->toBeTrue();
});

it('refuse de changer vers une chambre occupée', function () {
    $prise = Room::factory()->create();
    entrer(room: $prise);

    expect(fn () => app(ChangeRoom::class)->handle(entrer(), $prise, 45_000))->toThrow(HotelRuleException::class, 'déjà occupée');
});
