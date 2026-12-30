<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\CancelRefund;
use App\Hotel\Actions\ChangeCafStatus;
use App\Hotel\Actions\CheckIn;
use App\Hotel\Actions\DecideOverpayment;
use App\Hotel\Actions\RecordPayment;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveDepositPdf;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Jobs\ArchiveReceiptPdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\travelTo;

// Plan de tests (hotel-social-tests.md), sections C, D, E et G.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    // Les PDF ont leurs tests (DocumentsHotelTest) : les produire ici ralentirait tout
    Queue::fake([ArchiveInvoicePdf::class, ArchiveReceiptPdf::class, ArchiveDepositPdf::class]);
});

/** @return list<int> Reste dû de chaque facture, de la plus ancienne à la plus récente */
function restes(Stay $stay): array
{
    return array_values($stay->refresh()->invoices->map->remaining()->all());
}

/** Séjour à 450 € avec deux factures ouvertes (février, mars) ; janvier est payé à l'entrée. */
function sejourEnRetard(CafStatus $caf = CafStatus::None): Stay
{
    $stay = entrer(caf: $caf);
    nuitDu('2027-03-07');

    return $stay;
}

it('[14, 15] paie la facture la plus ancienne, puis la suivante', function () {
    $stay = sejourEnRetard();
    expect(restes($stay))->toBe([0, 45_000, 45_000]);

    payer($stay, 30_000);
    expect(restes($stay))->toBe([0, 15_000, 45_000]);

    payer($stay, 40_000);
    expect(restes($stay))->toBe([0, 0, 20_000]);
});

it('[16] affiche un trop-perçu et ne l’utilise jamais sans décision du patron', function () {
    $stay = entrer();
    payer($stay, 10_000);
    nuitDu('2027-02-07');

    expect(restes($stay))->toBe([0, 45_000])->and($stay->credit())->toBe(10_000);
});

it('[16] déduit des prochaines factures l’argent que le patron choisit de garder', function () {
    $stay = entrer();
    payer($stay, 60_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 60_000);

    nuitDu('2027-02-07');
    expect(restes($stay))->toBe([0, 0])->and($stay->credit())->toBe(15_000);

    nuitDu('2027-03-07');
    expect(restes($stay))->toBe([0, 0, 30_000])->and($stay->credit())->toBe(0);
});

it('[16] note l’argent rendu, qui ne sert plus à aucune facture', function () {
    $stay = entrer();
    payer($stay, 10_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 10_000);
    nuitDu('2027-02-07');

    expect(restes($stay))->toBe([0, 45_000])
        ->and($stay->credit())->toBe(0)
        ->and(Refund::sole()->amount_cents)->toBe(10_000)
        ->and(fn () => app(CancelPayment::class)->handle(Payment::latest('id')->firstOrFail()))->toThrow(HotelRuleException::class);
});

it('[16] ne garde que le montant décidé : une facture annulée plus tard rend l’argent au choix du patron', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 50_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 5_000);

    app(CancelInvoice::class)->handle($stay->invoices()->reorder('id', 'desc')->firstOrFail(), 'Essai');
    $stay->refresh();
    expect($stay->credit())->toBe(50_000)->and($stay->undecidedCredit())->toBe(45_000);

    nuitDu('2027-03-07');
    expect(restes($stay))->toBe([0, 0, 40_000])->and($stay->credit())->toBe(45_000)->and($stay->undecidedCredit())->toBe(45_000);
});

it('refait une facture annulée avec son argent, même si une partie était gardée pour la suivante', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    payer($stay, 50_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 5_000);
    nuitDu('2027-03-07');
    $fevrier = $stay->invoices()->whereDate('period_start', '2027-02-12')->sole();

    app(CancelInvoice::class)->handle($fevrier, 'Mauvais bouton');
    $refaite = app(RedoInvoice::class)->handle($fevrier);

    $stay->refresh();
    expect(Invoice::findOrFail($refaite->id)->remaining())->toBe(0)
        ->and($stay->balance())->toBe(40_000)
        ->and($stay->credit())->toBe(0);
});

it('garde l’avance annoncée à l’écran au moment du paiement', function () {
    $stay = entrer();
    app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 20_000, PaymentMethod::Transfer, keepSurplus: true);
    expect($stay->refresh()->undecidedCredit())->toBe(0)->and($stay->credit())->toBe(20_000);

    nuitDu('2027-02-07');
    expect(restes($stay))->toBe([0, 25_000])->and($stay->credit())->toBe(0);
});

it('annule un remboursement noté par erreur : le patron choisit à nouveau', function () {
    $stay = entrer();
    $paiement = payer($stay, 10_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 10_000);

    app(CancelRefund::class)->handle(Refund::sole());
    expect($stay->refresh()->undecidedCredit())->toBe(10_000);

    app(CancelPayment::class)->handle($paiement);
    expect($stay->refresh()->credit())->toBe(0);
});

it('refuse une décision prise sur un montant qui a changé (double appui)', function () {
    $stay = entrer();
    payer($stay, 10_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 10_000);

    expect(fn () => app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 10_000))->toThrow(HotelRuleException::class)
        ->and(Refund::count())->toBe(1);
});

it('[17] annule un paiement : le solde revient à sa valeur d’avant', function () {
    $stay = sejourEnRetard();
    $avant = restes($stay);
    $paiement = payer($stay, 60_000);

    app(CancelPayment::class)->handle($paiement);

    expect(restes($stay))->toBe($avant)
        ->and($paiement->refresh()->cancelled_at)->not->toBeNull()
        ->and(Payment::count())->toBe(2);
});

it('[17] remplace un paiement annulé par l’argent gardé pour la suite', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    $premier = payer($stay, 45_000);
    payer($stay, 20_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 20_000);

    app(CancelPayment::class)->handle($premier);

    expect(restes($stay))->toBe([0, 25_000])->and($stay->credit())->toBe(0);
});

it('[18] a toujours factures − paiements = solde − trop-perçu, quel que soit l’enchaînement', function () {
    $stay = entrer();
    $verifier = function () use ($stay): void {
        $stay->refresh();
        $factures = $stay->invoices->whereNull('cancelled_at')->sum(fn (Invoice $facture): int => $facture->total());
        $paiements = $stay->payments->whereNull('cancelled_at')->sum('amount_cents') - Refund::sum('amount_cents');
        expect($stay->balance() - $stay->credit())->toBe((int) ($factures - $paiements));
    };

    nuitDu('2027-02-07');
    $verifier();
    $paiement = payer($stay, 70_000);
    $verifier();
    app(CancelInvoice::class)->handle($stay->invoices()->reorder('id', 'desc')->firstOrFail(), 'Essai');
    $verifier();
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, $stay->refresh()->credit());
    nuitDu('2027-03-07');
    $verifier();
    app(CancelPayment::class)->handle($paiement);
    $verifier();
    payer($stay, 100_000, PayerKind::Caf);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, $stay->refresh()->credit());
    $verifier();
});

it('[19] compte juste au centime', function () {
    $stay = entrer(30_030);
    nuitDu('2027-02-07');
    payer($stay, 10_010);
    payer($stay, 10_010);
    payer($stay, 10_010);

    expect(restes($stay))->toBe([0, 0])->and($stay->credit())->toBe(0);
});

it('[20, 21, 22] facture le loyer complet et déduit ce que la CAF verse vraiment chaque mois', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    expect($stay->usualCafAmount())->toBeNull();

    nuitDu('2027-02-07');
    payer($stay, 28_000, PayerKind::Caf);
    expect(restes($stay))->toBe([0, 17_000])->and($stay->usualCafAmount())->toBe(28_000);
    payer($stay, 17_000);

    nuitDu('2027-03-07');
    payer($stay, 31_000, PayerKind::Caf);
    expect(restes($stay))->toBe([0, 0, 14_000])->and($stay->usualCafAmount())->toBe(31_000);

    $mars = $stay->invoices->last();
    expect($mars?->total())->toBe(45_000)->and($mars?->paid(PayerKind::Caf))->toBe(31_000)->and($mars?->paid(PayerKind::Tenant))->toBe(0);
});

it('[22] ignore un versement CAF annulé pour le montant habituel', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    payer($stay, 28_000, PayerKind::Caf);
    app(CancelPayment::class)->handle(payer($stay, 280_000, PayerKind::Caf));

    expect($stay->refresh()->usualCafAmount())->toBe(28_000);
});

it('[24] date les changements de situation CAF', function () {
    $stay = entrer(caf: CafStatus::Pending);
    app(ChangeCafStatus::class)->handle($stay, CafStatus::PaidToHotel, jour('2027-03-12'));

    $stay->refresh();
    expect($stay->cafStatusOn(jour('2027-03-11')))->toBe(CafStatus::Pending)
        ->and($stay->cafStatusOn(jour('2027-03-12')))->toBe(CafStatus::PaidToHotel);
});

it('[25] répartit un rappel de la CAF sur les factures anciennes et affiche le surplus', function () {
    $stay = sejourEnRetard(CafStatus::Pending);
    payer($stay, 100_000, PayerKind::Caf);

    expect(restes($stay))->toBe([0, 0, 0])->and($stay->credit())->toBe(10_000);
});

it('[26] ne fait entrer personne sans premier loyer complet ni caution', function (int $caution, int $paye) {
    $entrer = fn () => app(CheckIn::class)->handle(
        Room::factory()->create(), Person::factory()->create(), 1, 45_000, HotelCalendar::today(),
        CafStatus::None, $caution, $paye, PaymentMethod::Cash,
    );

    expect($entrer)->toThrow(HotelRuleException::class)->and(Stay::count())->toBe(0)->and(Payment::count())->toBe(0);
})->with(['sans caution' => [0, 45_000], 'loyer incomplet' => [30_000, 44_999]]);

it('[12] refuse trois personnes dans une chambre', function () {
    $entrer = fn () => app(CheckIn::class)->handle(
        Room::factory()->create(), Person::factory()->create(), 3, 45_000, HotelCalendar::today(),
        CafStatus::None, 30_000, 45_000, PaymentMethod::Cash,
    );

    expect($entrer)->toThrow(HotelRuleException::class, 'Pas plus de 2 personnes');
});

it('garde la caution à part : elle ne paie jamais un loyer', function () {
    $stay = entrer();

    expect($stay->deposit?->amount_cents)->toBe(30_000)
        ->and($stay->credit())->toBe(0)
        ->and((int) $stay->payments->sum('amount_cents'))->toBe(45_000);
});

it('refuse une chambre ou une personne déjà prise', function () {
    $person = Person::factory()->create();
    entrer(person: $person);

    expect(fn () => entrer(person: $person))->toThrow(HotelRuleException::class, 'a déjà une chambre');
});

it('refuse une arrivée pendant le séjour précédent de la chambre', function () {
    $room = Room::factory()->create();
    Stay::factory()->inRoom($room, 45_000, '2026-02-03', '2027-01-10')->create();

    expect(fn () => entrer(room: $room, arrivee: '2027-01-09'))->toThrow(HotelRuleException::class, 'encore occupée')
        ->and(entrer(room: $room, arrivee: '2027-01-10')->exists)->toBeTrue();
});

it('[35] numérote les reçus à part, pour les espèces seulement', function () {
    $stay = sejourEnRetard();
    $virement = payer($stay, 1_000);
    $especes = payer($stay, 1_000, comment: PaymentMethod::Cash);

    expect(Payment::oldest('id')->firstOrFail()->receipt_number)->toBe('R-2027-0001')
        ->and($virement->receipt_number)->toBeNull()
        ->and($especes->receipt_number)->toBe('R-2027-0002');
});

it('n’enregistre qu’un paiement pour un double appui', function () {
    $stay = sejourEnRetard();
    $cle = '3f0c5a52-0d0b-4c7e-9f0f-0a4f6f1f2b11';
    $envoyer = fn () => app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 10_000, PaymentMethod::Cash, submissionKey: $cle);

    expect($envoyer()->id)->toBe($envoyer()->id)->and(Payment::where('submission_key', $cle)->count())->toBe(1);
});

it('ne confond pas un nouveau paiement avec l’ancien envoyé par le même formulaire', function () {
    $stay = sejourEnRetard();
    $cle = '3f0c5a52-0d0b-4c7e-9f0f-0a4f6f1f2b11';
    $envoyer = fn (int $cents) => app(RecordPayment::class)->handle($stay, PayerKind::Tenant, $cents, PaymentMethod::Cash, submissionKey: $cle);
    $faux = $envoyer(4_500);

    expect(fn () => $envoyer(45_000))->toThrow(HotelRuleException::class);
    app(CancelPayment::class)->handle($faux);
    expect(fn () => $envoyer(4_500))->toThrow(HotelRuleException::class);
});

it('refuse un paiement nul ou daté dans le futur', function () {
    $stay = entrer();

    expect(fn () => payer($stay, 0))->toThrow(HotelRuleException::class)
        ->and(fn () => app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 100, PaymentMethod::Cash, jour('2027-01-13')))->toThrow(HotelRuleException::class);
});

it('[43] trace paiements, annulations et remboursements, sans donnée personnelle', function () {
    $stay = entrer(person: Person::factory()->create(['last_name' => 'Nomsecret', 'phone' => '0600000000']));
    app(CancelPayment::class)->handle(payer($stay, 5_000));
    payer($stay, 5_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Refunded, 5_000);
    app(CancelInvoice::class)->handle(Invoice::sole(), 'Motif avec Nomsecret');

    expect(ActivityEntry::pluck('action')->unique()->all())->toContain(
        'hotel.sejour.entree', 'hotel.paiement.recu', 'hotel.paiement.annule', 'hotel.trop_percu.refunded', 'hotel.facture.annulee',
    );
    expect(ActivityEntry::all()->toJson())->not->toContain('Nomsecret')
        ->and(ActivityEntry::all()->toJson())->not->toContain('0600000000');
});
