<?php

use App\Activity\Models\ActivityEntry;
use App\Documents\Models\Document;
use App\Hotel\Actions\CancelCheckIn;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\FinishInspection;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Hotel\Services\Standing;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : facturer ce que le locataire perd ou abîme, avec les éléments de l'état des lieux.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

/** Entré, avec un état des lieux : 2 clés, 1 badge, matelas usé. */
function locataireAvecEtatDesLieux(CafStatus $caf = CafStatus::None): Stay
{
    $stay = entrer(caf: $caf, person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), etatDesLieux: false);
    $inspection = app(StartInspection::class)->handle($stay);
    app(UpdateInspection::class)->handedOver($inspection, keys: 2);
    app(UpdateInspection::class)->item($inspection->items()->where('label', 'Matelas')->sole(), ItemState::Worn, 'Tache');
    app(FinishInspection::class)->handle($inspection, InspectionMode::Refused, $inspection->refresh()->fingerprint(), reason: 'Essai');

    return $stay->refresh();
}

/** @return array<string, mixed> */
function ligneDivers(string $code, string $montant, int $quantite = 1, string $libelle = ''): array
{
    return ['code' => $code, 'quantite' => $quantite, 'montant' => $montant, 'libelle' => $libelle];
}

/**
 * @param  list<array<string, mixed>>  $lignes
 * @param  array<string, mixed>  $change
 * @return TestResponse<Response>
 */
function facturerDivers(Stay $stay, array $lignes, array $change = []): TestResponse
{
    return post("/hotel/locataires/{$stay->id}/facture-divers", ['cle' => fake()->uuid(), 'lignes' => $lignes, 'remarque' => '', 'date' => '', ...$change]);
}

function divers(Stay $stay): Invoice
{
    return $stay->invoices()->where('kind', InvoiceKind::Extra)->reorder('id', 'desc')->firstOrFail();
}

it('propose les éléments de l’état des lieux, avec leur état à l’entrée et ce qui a été remis', function () {
    $stay = locataireAvecEtatDesLieux();

    get("/hotel/locataires/{$stay->id}/facture-divers")->assertInertia(fn (Assert $page) => $page->component('Hotel/FactureDivers')
        ->where('options.0', ['code' => 'cle', 'titre' => 'Clé', 'maximum' => 2, 'entree' => null, 'prix_cents' => null, 'sortie' => null])
        ->where('options.1.titre', 'Badge')->where('options.1.maximum', 1)
        ->where('options.12', ['code' => 'mattress', 'titre' => 'Matelas', 'maximum' => 1, 'entree' => 'Usé · Tache', 'prix_cents' => null, 'sortie' => null])
        ->has('options', 17));
});

it('fait une facture avec quantités, remarque et photos, sans parler de la CAF', function () {
    $stay = locataireAvecEtatDesLieux();
    $envoi = ['remarque' => 'Matelas brûlé', 'cle' => fake()->uuid(), 'photos' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)]];
    $lignes = [ligneDivers('cle', '15', 2), ligneDivers('mattress', '120,50'), ligneDivers('other', '10', libelle: 'Rideau')];
    facturerDivers($stay, $lignes, $envoi)->assertSessionHasNoErrors()->assertRedirect('/hotel/factures/'.divers($stay)->id);
    // Double appui
    facturerDivers($stay, $lignes, $envoi);

    $facture = divers($stay);
    expect($stay->invoices()->where('kind', InvoiceKind::Extra)->count())->toBe(1)
        ->and([$facture->number, $facture->total(), $facture->due_date->toDateString()])->toBe(['2027-0002', 16_050, '2027-01-12'])
        ->and($facture->lines->pluck('label')->all())->toBe(['Clé perdue', 'Remise en état : Matelas', 'Rideau'])
        ->and($facture->fileTitle())->toBe('FACTURE MARTIN DIVERS JANVIER 2027')
        ->and((string) json_encode(ActivityEntry::all()))->not->toContain('brûlé');

    $texte = (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.facture', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$facture->print_data ?? []])->render()));
    expect($texte)->toContain('Clé perdue (2 × 15,00 €)30,00 €')->toContain('Matelas brûlé')->toContain('160,50 €')
        ->and(str_contains($texte, 'CAF'))->toBeFalse();
    $pdf = app(HotelDocuments::class)->invoice($facture)->contents();
    expect($pdf)->toContain('/Count 2')->and($facture->documents()->count())->toBe(1)->and($facture->photos()->count())->toBe(2);
    get("/hotel/factures/{$facture->id}")->assertInertia(fn (Assert $page) => $page->where('facture.divers', true)->where('facture.corrigeable', false)
        ->where('facture.lignes.0', ['libelle' => 'Clé perdue × 2', 'cents' => 3_000]));
});

it('repropose le dernier prix, tous locataires confondus', function () {
    $stay = locataireAvecEtatDesLieux();
    facturerDivers($stay, [ligneDivers('cle', '15')]);
    facturerDivers($stay, [ligneDivers('cle', '18')]);
    facturerDivers($stay, [ligneDivers('cle', '99')]);
    app(CancelInvoice::class)->handle(divers($stay), 'Essai');

    get('/hotel/locataires/'.entrer()->id.'/facture-divers')->assertInertia(fn (Assert $page) => $page->where('options.0.prix_cents', 1_800));
});

it('refuse plus de clés que remises, un élément inconnu, rien, ou « Autre » sans texte', function () {
    $stay = locataireAvecEtatDesLieux();

    facturerDivers($stay, [ligneDivers('cle', '15', 3)])->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'pas plus de 2'));
    facturerDivers($stay, [ligneDivers('bathroom', '15')])->assertSessionHas('error');
    facturerDivers($stay, [])->assertSessionHasErrors('lignes');
    facturerDivers($stay, [ligneDivers('cle', '0')])->assertSessionHasErrors('lignes.0.montant');
    facturerDivers($stay, [ligneDivers('other', '15')])->assertSessionHasErrors('lignes.0.libelle');
    facturerDivers($stay, [ligneDivers('cle', '15')], ['date' => '2027-01-11'])->assertSessionHasErrors('date');

    expect($stay->invoices()->where('kind', InvoiceKind::Extra)->count())->toBe(0);
});

it('ne garde ni facture ni photo si une image est illisible', function () {
    $stay = locataireAvecEtatDesLieux();
    // En-tête d'image correct, contenu coupé
    $coupee = substr((string) UploadedFile::fake()->image('a.png', 300, 300)->get(), 0, 60);
    facturerDivers($stay, [ligneDivers('cle', '15')], ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->createWithContent('b.png', $coupee)]]);

    expect($stay->invoices()->where('kind', InvoiceKind::Extra)->count())->toBe(0)
        ->and(Document::where('type', Invoice::PHOTO)->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('factures'))->toBe([]);
});

it('n’est jamais payée par la CAF, ni attendue d’elle', function () {
    $stay = locataireAvecEtatDesLieux(CafStatus::PaidToHotel);
    facturerDivers($stay, [ligneDivers('mattress', '120')]);
    nuitDu('2027-02-07');
    travelTo('2027-02-12 09:00:00 UTC');

    // Loyer de février 450 €, la CAF verse 280 € : la facture divers est plus ancienne, mais n'y touche pas
    payer($stay, 28_000, PayerKind::Caf);
    expect(divers($stay)->remaining())->toBe(12_000);
    // Plus que tout le loyer : le reste est un trop-perçu, pas un paiement du matelas
    payer($stay, 30_000, PayerKind::Caf);
    expect(divers($stay)->remaining())->toBe(12_000)->and($stay->refresh()->credit())->toBe(13_000);

    nuitDu('2027-03-07');
    $etat = Standing::of(Stay::with(Standing::RELATIONS)->findOrFail($stay->id));
    expect($etat->tenantPartOf(divers($stay)))->toBe(12_000);
});

it('s’encaisse comme une autre facture, et dit « PAYÉE »', function () {
    $stay = locataireAvecEtatDesLieux();
    facturerDivers($stay, [ligneDivers('badge', '20')]);
    payer($stay, 2_000, comment: PaymentMethod::Cash);

    expect(divers($stay)->print_data['payee_le'] ?? null)->toBe('12 janvier 2027')->and(divers($stay)->print_data['photos'] ?? null)->toBe([]);
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->where('payees.1.sorte', 'Divers : perte ou dégât'));
});

it('se paie avec la caution au départ, et se fait aussi après', function () {
    $stay = locataireAvecEtatDesLieux();
    facturerDivers($stay, [ligneDivers('mattress', '120')]);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::KeptForDebt, PaymentMethod::Cash);
    expect(divers($stay)->remaining())->toBe(0)
        ->and([$stay->refresh()->deposit?->kept_cents, $stay->deposit?->returned_cents])->toBe([12_000, 18_000]);

    facturerDivers($stay, [ligneDivers('cle', '15')])->assertSessionHasNoErrors();
    expect(divers($stay)->remaining())->toBe(1_500);
});

it('ne se refait pas une fois annulée, et empêche d’effacer l’entrée', function () {
    $stay = locataireAvecEtatDesLieux();
    facturerDivers($stay, [ligneDivers('cle', '15')]);
    expect(CancelCheckIn::isPossible($stay))->toBeFalse();

    $facture = divers($stay);
    app(CancelInvoice::class)->handle($facture, 'Essai');
    expect(fn () => app(RedoInvoice::class)->handle($facture))->toThrow(HotelRuleException::class, 'nouvelle')->and(CancelCheckIn::isPossible($stay))->toBeTrue();
});
