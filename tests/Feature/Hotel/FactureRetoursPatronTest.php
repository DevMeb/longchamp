<?php

use App\Documents\Models\Document;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelDocuments;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

// Premiers retours du patron, 29/12/2026 : cumul, en-tête, RIB, noms des PDF, liste, réédition.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2026-12-29 10:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
});

function repriseFictive(int $jour, int $doit = 0, string $nom = 'Martin', CafStatus $caf = CafStatus::None, ?int $cafHabituel = null, int $cafDue = 0): Stay
{
    return app(ResumeStay::class)->handle(
        Room::factory()->create(), Person::factory()->create(['first_name' => 'Léa', 'last_name' => $nom]),
        1, 45_000, jour('2026-06-01'), $jour, $caf, $doit, usualCafCents: $cafHabituel, openingCafDueCents: $cafDue,
    );
}

function loyerDe(Stay $stay): Invoice
{
    return $stay->invoices()->where('kind', InvoiceKind::Rent)->reorder('id', 'desc')->firstOrFail();
}

function imprimee(Invoice $facture): string
{
    return view('pdf.facture', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$facture->print_data ?? []])->render();
}

it('rappelle la dette des mois précédents et donne le total à payer', function () {
    $facture = loyerDe(repriseFictive(30, doit: 12_000));

    expect($facture->total())->toBe(45_000)
        ->and($facture->print_data)->toMatchArray(['anterieur' => "120,00\u{00A0}€", 'anterieur_numeros' => '2026-0001', 'attendu_caf' => null, 'a_payer' => "570,00\u{00A0}€"])
        ->and(imprimee($facture))->toContain('Reste dû des mois précédents')->toContain('au 29 décembre 2026')->toContain("570,00\u{00A0}€");
});

it('ne parle ni de dette ni de CAF quand il n’y en a pas', function () {
    $facture = loyerDe(repriseFictive(30));

    expect($facture->print_data)->toMatchArray(['anterieur' => null, 'attendu_caf' => null, 'a_payer' => "450,00\u{00A0}€"])
        ->and(str_contains(imprimee($facture), 'mois précédents'))->toBeFalse()
        ->and(str_contains(imprimee($facture), 'Attendu de la CAF'))->toBeFalse();
});

it('ne réclame pas au locataire la part attendue de la CAF, mois précédents compris', function () {
    $stay = repriseFictive(30, doit: 40_000, caf: CafStatus::PaidToHotel, cafHabituel: 28_000, cafDue: 28_000);
    $facture = loyerDe($stay);

    // Dette 400 (dont 280 de la CAF) + loyer 450 (dont 280 de la CAF)
    expect($facture->print_data)->toMatchArray(['anterieur' => "400,00\u{00A0}€", 'attendu_caf' => "560,00\u{00A0}€", 'a_payer' => "290,00\u{00A0}€"])
        ->and(imprimee($facture))->toContain('Reste à payer par le locataire');
});

it('ne compte ni une dette réglée, ni une facture annulée, ni un mois plus récent', function () {
    $stay = repriseFictive(30, doit: 12_000);
    $premier = loyerDe($stay);
    payer($stay, 12_000);
    nuitDu('2027-01-26');
    $deuxieme = loyerDe($stay);
    expect($deuxieme->print_data)->toMatchArray(['anterieur' => "450,00\u{00A0}€", 'anterieur_numeros' => $premier->number, 'a_payer' => "900,00\u{00A0}€"]);

    $premier->update(['cancelled_at' => now(), 'cancel_reason' => 'Essai']);
    $documents = app(HotelDocuments::class);
    expect($documents->invoiceData($deuxieme, 2)['anterieur'])->toBeNull();

    $premier->update(['cancelled_at' => null]);
    expect($documents->invoiceData($premier, 2)['anterieur'])->toBeNull();
});

it('imprime le RCS avec le SIREN à la place du SIRET, et un RIB lisible', function (string $rcs) {
    Establishment::current()->update(['rcs' => $rcs, 'iban' => 'fr7630006000011234567890189', 'bic' => 'FICTFRPP', 'bank_name' => 'Banque Fictive']);

    $texte = imprimee(loyerDe(repriseFictive(30)));
    expect($texte)->toContain('RCS MEAUX 123 456 789')
        ->toContain('FR76 3000 6000 0112 3456 7890 189')->toContain('Banque Fictive')->toContain('FICTFRPP')
        ->toContain('Société Fictive')->toContain('2026-0001 MARTIN')
        ->and(str_contains($texte, 'SIRET') || str_contains($texte, '12345678900011'))->toBeFalse();
})->with(['123 456 789 R.C.S. Meaux', 'RCS Meaux B 123456789', 'Meaux']);

it('imprime le SIREN seul quand la ville du RCS manque', function () {
    expect(Establishment::current()->registration())->toBe('SIREN 123 456 789');
});

it('corrige aussi le nom dans la référence du virement', function () {
    $stay = repriseFictive(30, nom: 'Martn');
    app(CorrectTenant::class)->handle($stay, 'Léa', 'Martin', null, null, null);

    expect(loyerDe($stay)->print_data)->toMatchArray(['locataire' => 'Léa Martin', 'reference' => '2026-0001 MARTIN', 'version' => 2]);
});

it('nomme le PDF comme demandé par le patron, sans confondre la dette et le loyer du même mois', function () {
    actingAs(User::factory()->patron()->create());
    $stay = repriseFictive(30, doit: 12_000, nom: 'Rivière N’Sumbu');
    [$dette, $loyer] = [$stay->invoices()->firstOrFail(), loyerDe($stay)];

    expect(get("/hotel/factures/{$loyer->id}/pdf")->headers->get('Content-Disposition'))->toBe('inline; filename="FACTURE RIVIERE N SUMBU DECEMBRE 2026.pdf"')
        ->and($dette->fileTitle())->toBe('FACTURE RIVIERE N SUMBU RESTE DU DECEMBRE 2026');
    get("/hotel/factures/{$loyer->id}")->assertInertia(fn (Assert $page) => $page->where('facture.fichier', 'FACTURE RIVIERE N SUMBU DECEMBRE 2026'));
});

it('dit dans la liste ce qu’est chaque facture, et sépare celles à venir', function () {
    actingAs(User::factory()->patron()->create());
    repriseFictive(30, doit: 12_000);
    repriseFictive(1, nom: 'Durand');

    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->has('pas_payees', 3)
        ->where('pas_payees.0.sorte', 'Reste dû avant l’appli')->where('pas_payees.0.a_venir', false)
        ->where('pas_payees.1.sorte', 'Loyer du 30 déc. au 29 janv.')->where('pas_payees.1.a_venir', false)
        ->where('pas_payees.2.sorte', 'Loyer du 1er janv. au 31 janv.')->where('pas_payees.2.a_venir', true));
    get('/hotel/factures?mois=2027-01')->assertInertia(fn (Assert $page) => $page->has('pas_payees', 1)->where('pas_payees.0.a_venir', false));
});

it('refuse un PDF sans cachet quand l’image enregistrée est illisible', function () {
    Queue::fake();
    $facture = loyerDe(repriseFictive(30));
    Establishment::current()->update(['stamp_path' => 'etablissement/cachet.jpeg']);

    expect(fn () => app(HotelDocuments::class)->invoice($facture))->toThrow(RuntimeException::class, 'cachet')
        ->and(Document::count())->toBe(0);
});

it('réédite une seule fois les factures à l’ancien format, avec le même numéro et l’ancien PDF gardé', function () {
    $stay = repriseFictive(30, doit: 12_000);
    $facture = loyerDe($stay);
    $annulee = $stay->invoices()->firstOrFail();
    foreach ([$facture, $annulee] as $ancienne) {
        $ancienne->update(['print_data' => array_diff_key($ancienne->print_data ?? [], array_flip(['situation_le', 'anterieur', 'anterieur_numeros', 'attendu_caf', 'a_payer']))]);
    }
    $annulee->update(['cancelled_at' => now(), 'cancel_reason' => 'Essai']);

    artisan('hotel:factures-reediter')->expectsOutputToContain('1 facture')->assertSuccessful();
    expect($facture->documents()->count())->toBe(1);

    artisan('hotel:factures-reediter', ['--enregistrer' => true])->assertSuccessful();
    artisan('hotel:factures-reediter', ['--enregistrer' => true])->assertSuccessful();

    expect($facture->documents()->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and($facture->documents()->pluck('number')->unique()->all())->toBe([$facture->number])
        ->and($facture->refresh()->print_data)->toHaveKey('a_payer')
        ->and($annulee->documents()->count())->toBe(1);
});

it('imprime encore une facture dont le contenu date de l’ancien format', function () {
    $facture = loyerDe(repriseFictive(30));
    $facture->print_data = array_diff_key($facture->print_data ?? [], array_flip(['situation_le', 'anterieur', 'anterieur_numeros', 'attendu_caf', 'a_payer']));

    expect(imprimee($facture))->toContain('Reste à payer')->toContain("450,00\u{00A0}€");
});
