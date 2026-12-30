<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\DecideOverpayment;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelDocuments;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : les factures partent chez le comptable, le PDF d'une facture payée doit le dire. Loyer 450 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
});

/** Facture de février, à payer. */
function factureDeFevrier(Stay $stay): Invoice
{
    nuitDu('2027-02-07');
    travelTo('2027-02-12 09:00:00 UTC');

    return $stay->invoices()->reorder('id', 'desc')->firstOrFail();
}

/** @return array{mixed, mixed} version, jour du paiement complet */
function etatImprime(Invoice $facture): array
{
    $donnees = $facture->refresh()->print_data ?? [];

    return [$donnees['version'], $donnees['payee_le']];
}

function textePdf(Invoice $facture): string
{
    return (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.facture', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$facture->refresh()->print_data ?? []])->render()));
}

it('refait le PDF avec « PAYÉE » quand la facture est soldée, sous le même numéro', function () {
    $facture = factureDeFevrier($stay = entrer());
    expect(etatImprime($facture))->toBe([1, null])->and(textePdf($facture))->toContain('À payer avant le')->toContain('Pour payer par virement');

    payer($stay, 45_000);

    $texte = textePdf($facture);
    expect(etatImprime($facture))->toBe([2, '12 février 2027'])
        ->and($texte)->toContain('PAYÉE le 12 février 2027')->toContain('Virement reçu le 12 février 2027450,00 €')->toContain('Reste à payer0,00 €')
        ->and(str_contains($texte, 'À payer avant') || str_contains($texte, 'Pour payer par virement'))->toBeFalse()
        ->and($facture->documents()->orderBy('version')->pluck('number', 'version')->all())->toBe([1 => $facture->number, 2 => $facture->number])
        ->and(app(HotelDocuments::class)->invoice($facture)->contents())->toContain('/Count 1');
});

it('attend que la CAF et le locataire aient tout payé, et garde le détail', function () {
    $facture = factureDeFevrier($stay = entrer(caf: CafStatus::PaidToHotel));
    payer($stay, 13_300, comment: PaymentMethod::Cash);
    expect(etatImprime($facture))->toBe([1, null]);

    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 31_700, PayerKind::Caf);

    expect(etatImprime($facture))->toBe([2, '5 mars 2027'])
        ->and(textePdf($facture))->toContain('Espèces reçues le 12 février 2027133,00 €')->toContain('CAF, virement reçu le 5 mars 2027317,00 €');
});

it('remet la facture à payer quand le paiement est annulé', function () {
    $facture = factureDeFevrier($stay = entrer());
    app(CancelPayment::class)->handle(payer($stay, 45_000));

    expect(etatImprime($facture))->toBe([3, null])->and(textePdf($facture))->toContain('À payer avant le');
});

it('ne fait qu’une version pour un arrivant, qui paie en entrant', function () {
    $facture = entrer()->invoices()->sole();

    expect(etatImprime($facture))->toBe([1, '12 janvier 2027'])
        ->and($facture->documents()->pluck('version')->all())->toBe([1])
        ->and(ActivityEntry::where('action', 'hotel.facture.reeditee')->count())->toBe(0);
});

it('dit « payée » aussi avec une avance gardée, ou l’argent d’une facture refaite', function () {
    $stay = entrer();
    payer($stay, 45_000);
    app(DecideOverpayment::class)->handle($stay, OverpaymentDecision::Keep, 45_000);
    $facture = factureDeFevrier($stay);
    expect(etatImprime($facture)[1])->toBe('12 janvier 2027');

    app(CancelInvoice::class)->handle($facture, 'Essai');
    $refaite = app(RedoInvoice::class)->handle($facture);
    expect($refaite->refresh()->remaining())->toBe(0)->and(etatImprime($refaite)[1])->toBe('12 janvier 2027');
});

it('ne réclame pas une autre dette sur une facture payée', function () {
    $stay = entrer();
    $fevrier = factureDeFevrier($stay);
    nuitDu('2027-03-07');
    $mars = $stay->invoices()->reorder('id', 'desc')->firstOrFail();
    travelTo('2027-03-12 09:00:00 UTC');
    payer($stay, 90_000);
    app(CancelInvoice::class)->handle($stay->invoices()->firstOrFail(), 'Essai');

    expect([$fevrier->refresh()->print_data['a_payer'] ?? null, $mars->refresh()->print_data['anterieur'] ?? null])->toBe(["0,00\u{00A0}€", null]);
});

it('rattrape une seule fois les factures payées avant cette version', function () {
    $facture = entrer()->invoices()->sole();
    $facture->update(['print_data' => array_diff_key($facture->print_data ?? [], array_flip(['payee_le', 'paiements', 'reste_cents']))]);

    artisan('hotel:factures-reediter')->expectsOutputToContain('1 facture')->assertSuccessful();
    artisan('hotel:factures-reediter', ['--enregistrer' => true])->assertSuccessful();
    artisan('hotel:factures-reediter')->expectsOutputToContain('0 facture')->assertSuccessful();

    expect(etatImprime($facture))->toBe([2, '12 janvier 2027']);
});
