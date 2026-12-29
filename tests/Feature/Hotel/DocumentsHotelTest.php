<?php

use App\Documents\Models\Document;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\CorrectInvoice;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Services\HotelDocuments;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
    etablissementFictif();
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
        ->toContain('du 12 janvier au 11 février 2027')->toContain('SIREN 123 456 789')->toContain('Mention TVA fictive');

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
        ->expectsQuestion('Raison sociale', 'Société Fictive')
        ->expectsQuestion('Nom commercial', 'Hôtel Fictif')
        ->expectsQuestion('Adresse complète', '1 rue du Test')
        ->expectsQuestion('SIRET', '123 456 789 00011')
        ->expectsQuestion('IBAN', 'FR76 3000 6000 0112 3456 7890 189')
        ->expectsQuestion('Mention TVA (voir avec le comptable)', 'Mention fictive')
        ->expectsQuestion('RCS (ville et numéro)', '')
        ->expectsQuestion('BIC', '')
        ->expectsQuestion('Banque', '')
        ->expectsQuestion('Téléphones', '')
        ->expectsQuestion('E-mail', '')
        ->assertSuccessful();

    expect(Establishment::sole()->missing())->toBe([]);

    artisan('etablissement:definir', ['--signature' => base_path('composer.json')])->assertFailed();
});

it('refuse un IBAN dont la clé est fausse', function () {
    artisan('etablissement:definir')
        ->expectsQuestion('Raison sociale', 'Société Fictive')
        ->expectsQuestion('Nom commercial', 'Hôtel Fictif')
        ->expectsQuestion('Adresse complète', '1 rue du Test')
        ->expectsQuestion('SIRET', '12345678900011')
        ->expectsQuestion('IBAN', 'FR76 3000 6000 0112 3456 7890 188')
        ->assertFailed();
});

it('montre la dernière APL et les dernières espèces reçues, puis le reste et l’IBAN', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    travelTo('2027-02-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    nuitDu('2027-02-07');

    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();
    $texte = view('pdf.facture', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$facture->print_data ?? []])->render();
    expect($texte)->toContain('APL reçue de la CAF le 5 février 2027')->toContain("280,00\u{00A0}€")
        ->toContain('Espèces reçues le 12 janvier 2027')->toContain("450,00\u{00A0}€")
        ->toContain('FR76 3000 6000 0112 3456 7890 189')
        ->and(strpos($texte, 'APL reçue'))->toBeLessThan((int) strpos($texte, 'Reste à payer'));
});

it('montre le paiement d’entrée sur la facture d’arrivée', function () {
    entrer();

    expect(Invoice::sole()->print_data['reste'] ?? null)->toBe("0,00\u{00A0}€")
        ->and(Invoice::sole()->print_data['dernieres_especes']['montant'] ?? null)->toBe("450,00\u{00A0}€");
});

it('imprime facture et reçu sur une seule page, avec la police de la charte et sans le nom du tuteur', function () {
    Establishment::current()->update(['rcs' => '123 456 789 R.C.S. Paris', 'bic' => 'FICTFRPP', 'bank_name' => 'Banque Fictive', 'phone' => '01 00 00 00 00', 'email' => 'contact@hotel-fictif.test']);
    foreach (['signature_path' => 'signature.jpg', 'stamp_path' => 'cachet.jpg'] as $champ => $fichier) {
        Storage::disk('local')->put($fichier, (string) UploadedFile::fake()->image($fichier, 1000, 420)->get());
        Establishment::current()->update([$champ => $fichier]);
    }
    $stay = entrer(caf: CafStatus::PaidToHotel);
    app(SetGuardian::class)->handle($stay, 'UDAF Fictive', null, []);
    payer($stay, 10_000, PayerKind::Caf);
    nuitDu('2027-02-07');
    // Cas le plus chargé : une dette et une part de la CAF s'ajoutent sur la facture suivante
    nuitDu('2027-03-07');
    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();
    expect($facture->print_data['anterieur'] ?? null)->not->toBeNull()->and($facture->print_data['attendu_caf'] ?? null)->not->toBeNull();

    foreach ([app(HotelDocuments::class)->invoice($facture), app(HotelDocuments::class)->receipt($stay->payments()->firstOrFail())] as $document) {
        expect($document->contents())->toContain('/Count 1')->toContain('Atkinson');
    }
    $texte = view('pdf.facture', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$facture->print_data ?? []])->render();
    expect(str_contains($texte, 'UDAF Fictive'))->toBeFalse()
        ->and(Establishment::current()->registration())->toBe('RCS PARIS 123 456 789');
});
