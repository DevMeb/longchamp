<?php

use App\Documents\Models\Document;
use App\Hotel\Actions\CorrectInvoice;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Services\HotelDocuments;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

it('écrit la facture et le reçu avec les bonnes informations, sans date de naissance', function () {
    $stay = entrer(45_050, person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    $facture = Invoice::with(Invoice::POUR_CALCULS)->sole();
    $commun = ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, 'locataire' => $stay->person->fullName()];

    $texte = view('pdf.facture', [...$commun, 'facture' => $facture, 'chambre' => 'Chambre 3', 'parCaf' => 0, 'parLocataire' => 45_050])->render();
    expect($texte)->toContain('N° 2027-0001')->toContain('Léa Martin')->toContain('450,50')
        ->toContain('du 12 janvier au 11 février 2027')->toContain('SIRET 12345678900011')->toContain('Mention TVA fictive');

    $texte = view('pdf.recu', [...$commun, 'paiement' => Payment::sole(), 'enLettres' => app(HotelDocuments::class)->inWords(45_050),
        'factures' => Payment::sole()->allocations, 'avance' => 0, 'caution' => '300 €'])->render();
    expect($texte)->toContain('R-2027-0001')->toContain('quatre cent cinquante euros et cinquante centimes')->toContain('une caution de')
        ->and($texte)->not->toMatch('/naissance|né(e)? le/i');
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
