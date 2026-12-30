<?php

use App\Alerts\Models\Alert;
use App\Hotel\Actions\AddInspectionPhoto;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\FinishInspection;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Actions\RedoInspection;
use App\Hotel\Actions\RemoveInspectionPhoto;
use App\Hotel\Actions\ReopenStay;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ExitDifferences;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : état des lieux de sortie, comparé à l'entrée. Loyer 450 €, caution 300 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function finirEtatDesLieux(Inspection $inspection): Inspection
{
    app(FinishInspection::class)->handle($inspection, InspectionMode::Refused, $inspection->refresh()->fingerprint(), reason: 'Essai');

    return $inspection->refresh();
}

function noter(Inspection $inspection, string $element, ItemState $etat, ?string $remarque = null): void
{
    app(UpdateInspection::class)->item($inspection->items()->where('label', $element)->sole(), $etat, $remarque);
}

/** Entrée : 2 clés, 1 badge, réfrigérateur usé, le reste bon. */
function entreAvecEtatDesLieux(): Stay
{
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), etatDesLieux: false);
    $entree = app(StartInspection::class)->handle($stay);
    app(UpdateInspection::class)->handedOver($entree, keys: 2);
    noter($entree, 'Réfrigérateur', ItemState::Worn, 'Joint fatigué');
    finirEtatDesLieux($entree);

    return $stay->refresh();
}

/** Sortie : une clé manque, matelas abîmé avec photo, sol usé. */
function sortieAvecDegats(Stay $stay): Inspection
{
    $sortie = app(StartInspection::class)->forExit($stay);
    app(UpdateInspection::class)->handedOver($sortie, keys: 1);
    noter($sortie, 'Matelas', ItemState::Damaged, 'Brûlure');
    noter($sortie, 'Sol', ItemState::Worn);
    app(AddInspectionPhoto::class)->handle($sortie->items()->where('label', 'Matelas')->sole(), (string) UploadedFile::fake()->image('a.jpg', 800, 600)->get(), Str::lower(Str::random(30)));

    return finirEtatDesLieux($sortie);
}

it('part de l’état d’entrée, et montre l’entrée en face', function () {
    $stay = entreAvecEtatDesLieux();
    post("/hotel/locataires/{$stay->id}/etat-des-lieux/sortie")->assertRedirect();
    post("/hotel/locataires/{$stay->id}/etat-des-lieux/sortie");

    $sortie = Inspection::where('direction', InspectionDirection::Exit)->sole();
    expect([$sortie->keys_count, $sortie->badges_count])->toBe([2, 1])
        ->and($sortie->items()->where('label', 'Réfrigérateur')->sole()->state)->toBe(ItemState::Worn);
    get("/hotel/etats-des-lieux/{$sortie->id}")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.sortie', true)
        ->where('etat_des_lieux.entree.cles', 2)->where('etat_des_lieux.elements.13.avant', 'Usé · Joint fatigué')->where('etat_des_lieux.ecarts', [])->where('avec_contrat', false));
});

it('dit ce qui a changé : clé manquante et dégât à facturer, usure seulement montrée', function () {
    $sortie = sortieAvecDegats($stay = entreAvecEtatDesLieux());

    get("/hotel/etats-des-lieux/{$sortie->id}")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.ecarts', [
        ['code' => 'cle', 'titre' => 'Clé', 'quantite' => 1, 'texte' => 'un manque sur 2', 'facturer' => true, 'facture' => null],
        ['code' => 'floor', 'titre' => 'Sol', 'quantite' => 1, 'texte' => 'Bon → Usé', 'facturer' => false, 'facture' => null],
        ['code' => 'mattress', 'titre' => 'Matelas', 'quantite' => 1, 'texte' => 'Bon → Abîmé · Brûlure', 'facturer' => true, 'facture' => null],
    ]));
    get("/hotel/locataires/{$stay->id}/sortir")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.etape', 'fait')->where('etat_des_lieux.a_facturer', 2));

    $texte = (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.etat-des-lieux', [...app(HotelDocuments::class)->inspectionView($sortie), 'etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null])->render()));
    expect($texte)->toContain('État des lieux de sortie')->toContain('1 clé sur 2, 1 badge sur 1')->toContain('Comparé à l’état des lieux d’entrée du 12 janvier 2027')
        ->and(app(HotelDocuments::class)->inspection($sortie)->contents())->toContain('Atkinson');
});

it('préremplit la facture divers et y joint les photos de la sortie', function () {
    $sortie = sortieAvecDegats($stay = entreAvecEtatDesLieux());
    get("/hotel/locataires/{$stay->id}/facture-divers")->assertInertia(fn (Assert $page) => $page->where('photos_sortie', 1)
        ->where('options.0.sortie.quantite', 1)->where('options.12.sortie.facturer', true)->where('options.5.sortie.facturer', false)->where('options.4.sortie', null));

    post("/hotel/locataires/{$stay->id}/facture-divers", ['cle' => fake()->uuid(), 'photos_sortie' => true, 'lignes' => [['code' => 'mattress', 'quantite' => 1, 'montant' => '120']]])->assertSessionHasNoErrors();

    $facture = $stay->invoices()->where('kind', InvoiceKind::Extra)->sole();
    $photo = $sortie->photos()->sole();
    expect($facture->photos()->sole()->path)->toBe($photo->path)
        ->and(app(HotelDocuments::class)->invoice($facture)->contents())->toContain('/Count 2');

    // Refaire l'état des lieux et retirer la photo ne casse pas la facture
    $refait = app(RedoInspection::class)->handle($sortie);
    app(RemoveInspectionPhoto::class)->handle($refait, $refait->photos()->sole());
    expect($facture->photos()->sole()->contents())->not->toBeEmpty();
});

it('garde toute la caution quand la facture la dépasse, et laisse le reste dû', function () {
    sortieAvecDegats($stay = entreAvecEtatDesLieux());
    post("/hotel/locataires/{$stay->id}/facture-divers", ['cle' => fake()->uuid(), 'lignes' => [['code' => 'mattress', 'quantite' => 1, 'montant' => '480'], ['code' => 'cle', 'quantite' => 1, 'montant' => '20']]]);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::KeptForDebt, PaymentMethod::Cash);

    $facture = $stay->invoices()->where('kind', InvoiceKind::Extra)->sole();
    expect([$stay->refresh()->deposit?->kept_cents, $stay->deposit?->returned_cents])->toBe([30_000, 0])
        ->and($facture->remaining())->toBe(20_000)
        ->and($facture->print_data['payee_le'] ?? null)->toBeNull();
    get("/hotel/locataires/{$stay->id}/sortir/termine")->assertInertia(fn (Assert $page) => $page->where('doit_cents', 20_000)->where('caution.gardee_cents', 30_000));

    // Il paie le reste après son départ
    payer($stay, 20_000);
    expect($facture->refresh()->remaining())->toBe(0)->and($facture->print_data['payee_le'] ?? null)->toBe('12 janvier 2027');
});

it('se fait aussi sans état des lieux d’entrée, sans rien comparer aux clés', function () {
    $stay = app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::None, 0, 30_000);
    $sortie = app(StartInspection::class)->forExit($stay);
    app(UpdateInspection::class)->handedOver($sortie, keys: 0);
    noter($sortie, 'Porte et serrure', ItemState::Broken);
    finirEtatDesLieux($sortie);

    get("/hotel/etats-des-lieux/{$sortie->id}")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.entree', null)
        ->where('etat_des_lieux.ecarts', [['code' => 'door', 'titre' => 'Porte et serrure', 'quantite' => 1, 'texte' => 'En panne', 'facturer' => true, 'facture' => null]]));
    expect(app(HotelDocuments::class)->inspection($sortie)->contents())->toContain('Atkinson');
});

it('se rappelle une semaine après le départ, et se fait chambre vide', function () {
    $stay = entreAvecEtatDesLieux();
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::Returned, PaymentMethod::Cash);
    $alertes = function (string $jour): array {
        travelTo("{$jour} 09:00:00 UTC");
        app(GenerateAlerts::class)->handle();

        return Alert::whereNull('read_at')->pluck('data')->map(fn (mixed $data): string => (string) data_get($data, 'titre'))->all();
    };
    expect($alertes('2027-01-13'))->toBe(['État des lieux de sortie à finir : Léa M.']);

    $sortie = app(StartInspection::class)->forExit($stay);
    noter($sortie, 'Sol', ItemState::Damaged);
    finirEtatDesLieux($sortie);
    expect($alertes('2027-01-14'))->toBe([]);
});

it('concerne l’ancienne chambre après un changement', function () {
    $stay = entreAvecEtatDesLieux();
    $ancienne = $stay->currentOccupation;
    app(ChangeRoom::class)->handle($stay, Room::factory()->create(), 45_000);
    app(GenerateAlerts::class)->handle();
    expect(Alert::whereNull('read_at')->count())->toBe(1);

    post("/hotel/locataires/{$stay->id}/etat-des-lieux/sortie", ['occupation' => $ancienne?->id])->assertRedirect();
    expect(Inspection::where('direction', InspectionDirection::Exit)->sole()->stay_room_id)->toBe($ancienne?->id);
    post('/hotel/locataires/'.entrer()->id.'/etat-des-lieux/sortie', ['occupation' => $ancienne?->id])->assertSessionHasErrors('occupation');
});

it('est annulé quand la sortie est annulée, sans toucher à celui d’entrée', function () {
    $sortie = sortieAvecDegats($stay = entreAvecEtatDesLieux());
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), DepositSettlement::Returned, PaymentMethod::Cash);
    app(ReopenStay::class)->handle($stay);

    expect($sortie->refresh()->cancelled_at)->not->toBeNull()
        ->and(Inspection::valid()->sole()->direction)->toBe(InspectionDirection::Entry);
});

it('ne propose pas deux fois ce qui est déjà facturé, sauf si la facture est annulée', function () {
    $sortie = sortieAvecDegats($stay = entreAvecEtatDesLieux());
    post("/hotel/locataires/{$stay->id}/facture-divers", ['cle' => fake()->uuid(), 'lignes' => [['code' => 'mattress', 'quantite' => 1, 'montant' => '120']]])->assertSessionHasNoErrors();
    $facture = $stay->invoices()->where('kind', InvoiceKind::Extra)->sole();
    $ecart = fn (string $code): array => (array) collect(app(ExitDifferences::class)->of($sortie->refresh()))->firstWhere('code', $code);

    expect($ecart('mattress'))->toMatchArray(['facturer' => false, 'facture' => $facture->number])
        ->and($ecart('cle'))->toMatchArray(['facturer' => true, 'facture' => null]);
    get("/hotel/locataires/{$stay->id}/sortir")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.a_facturer', 1));

    $facture->update(['cancelled_at' => now()]);
    expect($ecart('mattress'))->toMatchArray(['facturer' => true, 'facture' => null]);
});
