<?php

use App\Activity\Models\ActivityEntry;
use App\Documents\Models\Document;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\RecordPayment;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\travelTo;

// Audit métier du 16/12/2026, § 2.1 et 3.1 : corriger une erreur faite en entrant un locataire.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function repris(int $jour = 20, int $solde = 0): Stay
{
    return app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), $jour, CafStatus::None, openingBalanceCents: $solde, depositCents: 30_000);
}

/**
 * @param  array<string, mixed>  $change
 * @return TestResponse<Response>
 */
function corriger(Stay $stay, array $change): TestResponse
{
    return put("/hotel/locataires/{$stay->id}/corriger", ['prenom' => $stay->person->first_name, 'nom' => $stay->person->last_name, ...$change]);
}

it('corrige le nom, et refait facture et reçu sous le même numéro', function () {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martn']));
    corriger($stay, ['nom' => 'Martin', 'telephone' => '06 00 00 00 00'])->assertSessionHas('success');

    $stay->refresh();
    expect($stay->person->fullName())->toBe('Léa Martin')->and($stay->person->phone)->toBe('06 00 00 00 00')
        ->and($stay->invoices->sole()->print_data)->toMatchArray(['locataire' => 'Léa Martin', 'version' => 2, 'numero' => '2027-0001'])
        ->and($stay->payments->sole()->print_data)->toMatchArray(['locataire' => 'Léa Martin', 'version' => 2])
        // L'ancienne version reste archivée
        ->and(Document::where('type', 'facture')->pluck('version')->all())->toBe([1, 2])
        ->and(Document::where('type', 'recu')->pluck('version')->all())->toBe([1, 2])
        ->and(str_contains(ActivityEntry::all()->toJson(), 'Martin'))->toBeFalse();
    get('/hotel/paiements/'.$stay->payments->sole()->id.'/recu')->assertOk();
});

it('corrige la caution, et le reçu qui la mentionne', function () {
    $stay = entrer();
    corriger($stay, ['caution' => '450'])->assertSessionHas('success');

    expect($stay->refresh()->deposit?->amount_cents)->toBe(45_000)
        ->and((string) ($stay->payments->sole()->print_data['caution'] ?? ''))->toContain('450')
        ->and($stay->invoices->sole()->print_data['version'] ?? null)->toBe(1);
    expect(ActivityEntry::where('action', 'hotel.caution.corrigee')->sole()->toJson())->toContain('30000')->toContain('45000');
    corriger($stay, ['caution' => '0'])->assertSessionHas('error');
});

it('change le jour de paiement d’un locataire repris avant sa première facture', function () {
    $stay = repris(jour: 28);
    get("/hotel/locataires/{$stay->id}/corriger")->assertInertia(fn (Assert $page) => $page->component('Hotel/Corriger')->where('jour', 28)->where('annulable', true));
    corriger($stay, ['jour' => '15'])->assertSessionHas('success');

    expect($stay->refresh()->billing_day)->toBe(15)->and(array_keys(periodes($stay)))->toBe(['2027-01-15']);
    corriger($stay, ['jour' => '20'])->assertSessionHas('error');
});

it('annule une entrée : chambre libre, argent et facture annulés, rien dans Partis', function (Closure $entree) {
    /** @var Stay $stay */
    $stay = $entree();
    $room = $stay->currentOccupation->room ?? throw new LogicException;
    post("/hotel/locataires/{$stay->id}/entree/annuler")->assertRedirect('/hotel');

    $stay = Stay::findOrFail($stay->id);
    expect($stay->status)->toBe(StayStatus::Cancelled)->and($stay->deposit)->toBeNull()
        ->and($stay->balance())->toBe(0)->and($stay->credit())->toBe(0)
        ->and(Invoice::valid()->count())->toBe(0);
    get('/hotel/locataires')->assertInertia(fn (Assert $page) => $page->has('presents', 0)->has('partis', 0));
    get("/hotel/chambres/{$room->number}")->assertInertia(fn (Assert $page) => $page->has('historique', 0)->where('chambre.occupant', null));
    // Tout de suite relouée, à la même personne, même pour une arrivée plus tôt
    expect(entrer(room: $room, arrivee: '2027-01-10', person: $stay->person)->status)->toBe(StayStatus::Active);
})->with([
    'arrivée aujourd’hui' => [fn () => entrer()],
    'arrivée future' => [fn () => entrer(arrivee: '2027-01-30')],
    'repris avec une dette' => [fn () => repris(solde: 12_000)],
    'repris avec une avance' => [fn () => repris(jour: 14, solde: -20_000)],
]);

it('n’annule plus une entrée quand autre chose est enregistré', function () {
    $paye = entrer();
    payer($paye, 5_000);
    $repris = repris();
    payer($repris, 5_000);
    $parti = entrer();
    app(CheckOut::class)->handle($parti, HotelCalendar::today(), null, PaymentMethod::Cash);

    foreach ([$paye, $repris, $parti] as $stay) {
        post("/hotel/locataires/{$stay->id}/entree/annuler")->assertSessionHas('error');
        expect($stay->refresh()->status)->not->toBe(StayStatus::Cancelled);
    }
});

it('refuse tout paiement ou facture sur une entrée annulée', function () {
    $stay = entrer();
    post("/hotel/locataires/{$stay->id}/entree/annuler");

    expect(fn () => app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 1_000, PaymentMethod::Cash))->toThrow(HotelRuleException::class, 'annulée')
        ->and(fn () => app(RedoInvoice::class)->handle(Invoice::sole()))->toThrow(HotelRuleException::class, 'annulée');
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.detail', 'Entrée annulée'));
});

it('efface la photo d’identité d’une personne entrée par erreur', function () {
    Room::factory()->create(['number' => '3']);
    post('/hotel/entrer', ['cle' => fake()->uuid(), 'chambre' => '3', 'prenom' => 'Léa', 'nom' => 'Martin', 'personnes' => 1, 'loyer' => '450', 'date' => '2027-01-12', 'deja_la' => false, 'caf' => 'none', 'caution' => '300', 'comment' => 'cash', 'identite' => UploadedFile::fake()->image('cni.jpg', 40, 30)])->assertSessionHasNoErrors();
    $chemin = Document::where('type', 'identite')->sole()->path;
    post('/hotel/locataires/'.Stay::sole()->id.'/entree/annuler');

    expect(Document::where('type', 'identite')->count())->toBe(0)->and(Storage::disk('local')->exists($chemin))->toBeFalse();
});

it('signale la dette d’un ancien locataire qui revient', function () {
    $stay = entrer();
    nuitDu('2027-02-20');
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);

    get('/hotel/entrer')->assertInertia(fn (Assert $page) => $page->where('anciens.0.doit_cents', 45_000));
});

it('ne perd pas le mois déjà échu quand le jour de paiement est corrigé après coup', function () {
    travelTo('2026-12-17 09:00:00 UTC');
    $stay = repris(jour: 28);
    travelTo('2026-12-22 09:00:00 UTC');
    corriger($stay, ['jour' => '20'])->assertSessionHas('success');

    expect(array_keys(periodes($stay->refresh())))->toBe(['2026-12-20']);
});

it('garde la caution sur le reçu d’arrivée quand seul le nom change', function () {
    $stay = entrer(arrivee: '2027-01-05');
    app(RecordPayment::class)->handle($stay, PayerKind::Tenant, 1_000, PaymentMethod::Cash, jour('2027-01-08'));
    corriger($stay, ['nom' => 'Nouveau']);

    expect($stay->payments()->reorder('id')->firstOrFail()->print_data['caution'] ?? null)->not->toBeNull();
});

it('refuse le formulaire d’une entrée annulée, et n’annule plus après 7 jours', function () {
    Room::factory()->create(['number' => '3']);
    $envoi = ['cle' => fake()->uuid(), 'chambre' => '3', 'prenom' => 'Léa', 'nom' => 'Martin', 'personnes' => 1, 'loyer' => '450', 'date' => '2027-01-12', 'deja_la' => false, 'caf' => 'none', 'caution' => '300', 'comment' => 'cash'];
    post('/hotel/entrer', $envoi);
    $stay = Stay::sole();
    post("/hotel/locataires/{$stay->id}/entree/annuler");
    post('/hotel/entrer', $envoi)->assertSessionHas('error');
    get("/hotel/entrer/{$stay->id}/termine")->assertNotFound();

    $autre = entrer();
    travelTo('2027-01-20 09:00:00 UTC');
    post("/hotel/locataires/{$autre->id}/entree/annuler")->assertSessionHas('error');
});
