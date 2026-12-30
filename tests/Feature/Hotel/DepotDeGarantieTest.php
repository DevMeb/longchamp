<?php

use App\Documents\Models\Document;
use App\Hotel\Actions\CancelCheckIn;
use App\Hotel\Actions\CheckIn;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026, pour le comptable : demande de dépôt de garantie, numérotée à part. Caution 300 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function depotDe(Stay $stay): Deposit
{
    return Deposit::where('stay_id', $stay->id)->sole();
}

function depotImprime(Deposit $depot): string
{
    return (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.depot-garantie', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$depot->refresh()->print_data ?? []])->render()));
}

it('fait à l’entrée une demande soldée, avec ses propres numéros, sans toucher à ceux des factures', function () {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), room: Room::factory()->create(['number' => '4']));
    $second = entrer();

    expect([depotDe($stay)->number, depotDe($second)->number])->toBe(['DG-2027-0001', 'DG-2027-0002'])
        ->and($stay->invoices()->sole()->number)->toBe('2027-0001')
        ->and($stay->invoices()->sole()->total())->toBe(45_000)
        ->and(depotImprime(depotDe($stay)))->toContain('Demande de dépôt de garantie')->toContain('Léa Martin')->toContain('Chambre 4')
        ->toContain('SOLDÉE')->toContain('trois cents euros')->toContain('en espèces, le 12 janvier 2027')->toContain('n’est pas un loyer');
});

it('compte la caution en espèces même quand le loyer est payé par virement', function () {
    $stay = app(CheckIn::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2027-01-12'), CafStatus::None, 30_000, 45_000, PaymentMethod::Transfer);

    expect(depotDe($stay)->method)->toBe(PaymentMethod::Cash)->and($stay->payments()->sole()->method)->toBe(PaymentMethod::Transfer);
});

it('ouvre le PDF, sur une page, et l’envoie au tuteur', function () {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    app(SetGuardian::class)->handle($stay, 'UDAF Fictive', null, [['nom' => 'Mme A', 'email' => 'a@udaf.test']]);
    $depot = depotDe($stay);

    get("/hotel/depots-de-garantie/{$depot->id}/pdf/voir")->assertInertia(fn (Assert $page) => $page
        ->where('fichier', 'DEPOT DE GARANTIE MARTIN JANVIER 2027')->where('retour', "/hotel/locataires/{$stay->id}")->where('tuteur.adresses', ['a@udaf.test']));
    expect(get("/hotel/depots-de-garantie/{$depot->id}/pdf")->assertOk()->getContent())->toContain('/Count 1')
        ->and(Document::where('type', 'depot_garantie')->sole()->number)->toBe('DG-2027-0001');

    get("/hotel/entrer/{$stay->id}/termine")->assertInertia(fn (Assert $page) => $page->where('depot', $depot->id)->where('facture', $stay->invoices()->sole()->id));
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.depot.numero', 'DG-2027-0001'));

    actingAs(User::factory()->create());
    get("/hotel/depots-de-garantie/{$depot->id}/pdf")->assertForbidden();
    get("/hotel/depots-de-garantie/{$depot->id}/pdf/voir")->assertForbidden();
});

it('garde le numéro et l’ancien PDF quand le montant ou le nom est corrigé', function () {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martn']));
    app(CorrectTenant::class)->handle($stay, 'Léa', 'Martin', null, 25_000, null);
    $depot = depotDe($stay);

    expect($depot->number)->toBe('DG-2027-0001')
        ->and(depotImprime($depot))->toContain('Léa Martin')->toContain('250,00 €')
        ->and($depot->documents()->orderBy('version')->pluck('version')->all())->toBe([1, 2]);
});

it('n’en fait pas pour un locataire déjà là, même si sa caution est corrigée', function () {
    $stay = app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::None, 0, 30_000);
    app(CorrectTenant::class)->handle($stay, 'Léa', 'Martin', null, 25_000, null);
    $depot = depotDe($stay);

    expect($depot->number)->toBeNull();
    get("/hotel/depots-de-garantie/{$depot->id}/pdf")->assertNotFound();
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.depot', null));
});

it('les range dans les factures du mois, à part, annulés compris', function () {
    $stay = entrer();
    app(CancelCheckIn::class)->handle(entrer());

    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->has('depots', 2)
        ->where('depots.0.numero', 'DG-2027-0001')->where('depots.0.cents', 30_000)->where('depots.0.etat', 'solde')->where('depots.1.etat', 'annule')
        ->has('payees', 1));
    get('/hotel/factures?mois=2027-02')->assertInertia(fn (Assert $page) => $page->has('depots', 0));
    expect(depotDe($stay)->cancelled_at)->toBeNull();
});
