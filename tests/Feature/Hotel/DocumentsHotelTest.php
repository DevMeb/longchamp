<?php

use App\Documents\Models\Document;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\CorrectInvoice;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Services\HotelDocuments;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

// Plan de tests, section G, n° 36 et 37. Le texte des PDF se contrôle sur la vue, avant sa conversion.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    Establishment::current()->update(['name' => 'Hôtel Fictif', 'address' => '1 rue du Test, 75000 Paris', 'siret' => '12345678900011', 'vat_notice' => 'Mention TVA fictive']);
});

it('[36] archive facture et reçu à l’émission, identiques à chaque ouverture', function () {
    entrer();
    $facture = Invoice::sole();
    $archive = Document::where('type', 'facture')->sole();
    $contenu = $archive->contents();

    expect($contenu)->toStartWith('%PDF-')
        ->and($archive->number)->toBe('2027-0001')
        ->and(Document::where('type', 'recu')->sole()->number)->toBe('R-2027-0001');

    Establishment::current()->update(['name' => 'Autre nom']);
    $rouvert = app(HotelDocuments::class)->invoice($facture);
    expect($rouvert->id)->toBe($archive->id)->and($rouvert->contents())->toBe($contenu);
});

it('garde la première version quand une facture est corrigée avant paiement', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();
    $premiere = $facture->documents()->sole()->contents();

    app(CorrectInvoice::class)->handle($facture, 40_000);

    expect($facture->documents()->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and($facture->documents()->where('version', 1)->sole()->contents())->toBe($premiere)
        ->and(app(HotelDocuments::class)->invoice($facture)->version)->toBe(2);
});

it('refuse d’ouvrir un document modifié ou disparu, au lieu de le refaire en douce', function () {
    entrer();
    $archive = Document::where('type', 'facture')->sole();
    Storage::disk('local')->put($archive->path, 'autre chose');

    expect(fn () => $archive->contents())->toThrow(RuntimeException::class);
});

it('n’expose aucune adresse publique pour les documents', function () {
    entrer();

    get('/storage/'.Document::firstOrFail()->path)->assertNotFound();
});

it('imprime la facture et le reçu d’arrivée avec les bonnes informations, sans date de naissance', function () {
    entrer(45_050, person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    $commun = ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null];

    $facture = view('pdf.facture', [...$commun, ...Invoice::sole()->print_data ?? []])->render();
    expect($facture)->toContain('N° 2027-0001')->toContain('Léa Martin')->toContain("450,50\u{00A0}€")
        ->toContain('du 12 janvier au 11 février 2027')->toContain('SIRET 12345678900011')->toContain('Mention TVA fictive');

    $recu = view('pdf.recu', [...$commun, ...Payment::sole()->print_data ?? []])->render();
    expect($recu)->toContain('R-2027-0001')->toContain('quatre cent cinquante euros et cinquante centimes')
        ->toContain("une caution de <strong>300,00\u{00A0}€")
        ->and($facture.$recu)->not->toMatch('/naissance|né(e)? le/i');
});

it('fige le contenu au moment du paiement, même si le PDF est fabriqué plus tard', function () {
    $stay = entrer();
    Queue::fake();
    nuitDu('2027-02-07');
    $premier = payer($stay, 10_000, comment: PaymentMethod::Cash);
    $second = payer($stay, 20_000, comment: PaymentMethod::Cash);
    app(CancelPayment::class)->handle($premier);

    expect($premier->refresh()->print_data['factures'][0]['reste'] ?? null)->toBe("350,00\u{00A0}€")
        ->and($second->refresh()->print_data['factures'][0]['reste'] ?? null)->toBe("150,00\u{00A0}€")
        ->and(app(HotelDocuments::class)->receipt($premier)->contents())->toStartWith('%PDF-');
});

it('n’archive aucun document tant que les informations de l’hôtel manquent', function () {
    Queue::fake();
    entrer();
    Establishment::current()->update(['siret' => null]);

    expect(fn () => app(HotelDocuments::class)->invoice(Invoice::sole()))->toThrow(RuntimeException::class, 'SIRET')
        ->and(Document::count())->toBe(0);

    Establishment::current()->update(['siret' => '12345678900011']);
    expect(app(HotelDocuments::class)->invoice(Invoice::sole())->version)->toBe(1);
});

it('saisit les informations de l’hôtel et refuse une image d’un autre format', function () {
    Establishment::query()->delete();

    artisan('etablissement:definir')
        ->expectsQuestion('Nom de l’hôtel', 'Hôtel Fictif')
        ->expectsQuestion('Adresse complète', '1 rue du Test')
        ->expectsQuestion('SIRET', '12345678900011')
        ->expectsQuestion('Mention TVA (voir avec le comptable)', 'Mention fictive')
        ->expectsQuestion('Téléphone', '')
        ->expectsQuestion('E-mail', '')
        ->expectsQuestion('IBAN', '')
        ->assertSuccessful();

    expect(Establishment::sole()->missing())->toBe([]);

    artisan('etablissement:definir', ['--signature' => base_path('composer.json')])->assertFailed();
});
