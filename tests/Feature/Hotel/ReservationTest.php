<?php

use App\Alerts\Models\Alert;
use App\Documents\Models\Document;
use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Actions\ReceiveDeposit;
use App\Hotel\Actions\ReserveStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Person;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : réserver, envoyer les deux documents, puis faire entrer une fois tout payé.
// Aujourd'hui : 2 janvier 2027. Arrivée le 6, loyer 450 €, caution 300 €.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-02 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function reserver(string $arrivee = '2027-01-06', ?Room $room = null, ?Person $person = null): Stay
{
    return app(ReserveStay::class)->handle($room ?? Room::factory()->create(), $person ?? Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), 1, 45_000, jour($arrivee), CafStatus::None, 30_000);
}

/** @return array<string, mixed> */
function formulaireReservation(string $chambre): array
{
    return ['cle' => fake()->uuid(), 'chambre' => $chambre, 'prenom' => 'Léa', 'nom' => 'Martin', 'personnes' => 1, 'loyer' => '450', 'date' => '2027-01-06', 'deja_la' => false, 'caf' => 'none', 'caution' => '300'];
}

it('tient la chambre et prépare les deux documents à payer, sans rien encaisser', function () {
    Room::factory()->create(['number' => '3']);
    $formulaire = formulaireReservation('3');
    post('/hotel/reserver', $formulaire)->assertSessionHasNoErrors();
    post('/hotel/reserver', $formulaire);

    $stay = Stay::sole();
    $facture = Invoice::sole();
    $depot = Deposit::sole();
    expect($stay->status)->toBe(StayStatus::Planned)
        ->and([$facture->number, $facture->remaining(), $facture->due_date->toDateString()])->toBe(['2027-0001', 45_000, '2027-01-06'])
        ->and([$depot->number, $depot->received_on])->toBe(['DG-2027-0001', null])
        ->and($stay->payments()->count())->toBe(0);

    $texte = (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.depot-garantie', ['etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, ...$depot->print_data ?? []])->render()));
    expect($texte)->toContain('Reste à payer300,00 €')->toContain('À payer avant l’arrivée')->and(str_contains($texte, 'SOLDÉE'))->toBeFalse();

    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->component('Hotel/Reservation')
        ->where('reservation.arrivee', '6 janv. 2027')->where('reservation.depot.etat', 'a_payer')->has('reservation.manque', 3));
    get("/hotel/depots-de-garantie/{$depot->id}/pdf")->assertOk();
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->has('pas_payees', 1)->where('depots.0.etat', 'a_payer'));
});

it('ne montre ni la chambre ni la personne comme libres, et ne les compte pas comme présentes', function () {
    $room = Room::factory()->create(['number' => '3']);
    $autre = Room::factory()->create(['number' => '4']);
    $stay = reserver(room: $room);

    get('/hotel/entrer')->assertInertia(fn (Assert $page) => $page->has('chambres', 1)->where('chambres.0.numero', '4')->where('reservation', false));
    get('/hotel/chambres/3')->assertInertia(fn (Assert $page) => $page->where('chambre.occupant.reserve', true)->where('chambre.occupant.depuis', '6 janv. 2027'));
    get('/hotel/locataires')->assertInertia(fn (Assert $page) => $page->has('presents', 0)->has('partis', 0)->has('reserves', 1)->where('reserves.0.detail', 'Arrive le 6 janv. 2027'));

    expect(fn () => reserver(room: $room, person: Person::factory()->create()))->toThrow(HotelRuleException::class, 'déjà réservée')
        ->and(fn () => reserver(room: $autre, person: $stay->person))->toThrow(HotelRuleException::class, 'réservation')
        ->and(fn () => app(ChangeRoom::class)->handle(entrer(room: $autre), $room, 45_000))->toThrow(HotelRuleException::class, 'déjà réservée');
});

it('fait entrer seulement quand le loyer et la caution sont payés et le jour arrivé', function () {
    $stay = reserver();
    $entrer = fn () => post("/hotel/locataires/{$stay->id}/reservation/entrer");

    $entrer()->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'loyer') && str_contains($message, 'caution') && str_contains($message, '6 janv.'));
    post("/hotel/locataires/{$stay->id}/paiements", ['qui' => 'tenant', 'montant' => '450', 'comment' => 'transfer', 'cle' => fake()->uuid()])->assertSessionHasNoErrors();
    post("/hotel/locataires/{$stay->id}/reservation/caution")->assertSessionHas('success');
    $entrer()->assertSessionHas('error', fn (string $message): bool => ! str_contains($message, 'loyer') && str_contains($message, '6 janv.'));
    expect($stay->refresh()->status)->toBe(StayStatus::Planned);

    travelTo('2027-01-06 09:00:00 UTC');
    $entrer()->assertRedirect("/hotel/entrer/{$stay->id}/termine");
    $entrer()->assertRedirect("/hotel/entrer/{$stay->id}/termine");

    $facture = $stay->invoices()->sole();
    expect($stay->refresh()->status)->toBe(StayStatus::Active)
        ->and($facture->number)->toBe('2027-0001')
        ->and($facture->print_data['a_payer'] ?? null)->toBe("0,00\u{00A0}€")
        ->and($facture->documents()->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and(Deposit::sole()->documents()->orderBy('version')->pluck('number', 'version')->all())->toBe([1 => 'DG-2027-0001', 2 => 'DG-2027-0001'])
        ->and(Deposit::sole()->method)->toBe(PaymentMethod::Cash);
    get("/hotel/entrer/{$stay->id}/termine")->assertInertia(fn (Assert $page) => $page->where('encaisse_cents', 75_000)->where('recu', null));
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->component('Hotel/Locataire'));

    // Ensuite, comme tout le monde : la facture suivante arrive cinq jours avant
    nuitDu('2027-02-01');
    expect($stay->invoices()->count())->toBe(2);
});

it('met la facture à jour dès que le loyer est payé, et quand ce paiement est annulé', function () {
    $stay = reserver();
    $facture = $stay->invoices()->sole();
    $imprime = fn (): array => [$facture->refresh()->print_data['version'] ?? null, $facture->print_data['a_payer'] ?? null];
    expect($imprime())->toBe([1, "450,00\u{00A0}€"]);

    $paiement = payer($stay, 45_000);
    expect($imprime())->toBe([2, "0,00\u{00A0}€"]);
    app(CancelPayment::class)->handle($paiement);
    expect($imprime())->toBe([3, "450,00\u{00A0}€"]);
});

it('ne crée aucune autre facture tant que la personne n’est pas entrée', function () {
    $stay = reserver();
    travelTo('2027-02-10 00:30:00 UTC');
    artisan('hotel:factures')->assertSuccessful();

    expect($stay->invoices()->count())->toBe(1);
});

it('remet la caution à payer si le patron s’est trompé', function () {
    $stay = reserver();
    app(ReceiveDeposit::class)->handle($stay);
    app(ReceiveDeposit::class)->handle($stay);
    expect(Deposit::sole()->print_data['version'] ?? null)->toBe(2)->and(Deposit::sole()->print_data['recu_le'] ?? null)->toBe('2 janvier 2027');

    post("/hotel/locataires/{$stay->id}/reservation/caution/annuler")->assertSessionHas('success');
    expect(Deposit::sole()->received_on)->toBeNull()->and(Deposit::sole()->print_data['recu_le'] ?? null)->toBeNull();
});

it('annule une réservation sans paiement : chambre libre, documents annulés, numéros gardés', function () {
    $room = Room::factory()->create(['number' => '3']);
    $stay = reserver(room: $room);
    post("/hotel/locataires/{$stay->id}/reservation/annuler")->assertRedirect('/hotel');

    expect($stay->refresh()->status)->toBe(StayStatus::Cancelled)
        ->and(Invoice::sole()->cancel_reason)->toBe('Réservation annulée')
        ->and(Deposit::sole()->cancelled_at)->not->toBeNull()
        ->and(Refund::count())->toBe(0);
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->has('annulees', 1)->where('depots.0.etat', 'annule'));
    get('/hotel/chambres/3')->assertInertia(fn (Assert $page) => $page->where('chambre.occupant', null)->has('historique', 0));

    // La chambre et la personne peuvent servir à nouveau, avec de nouveaux numéros
    $second = reserver(room: $room, person: $stay->person);
    expect($second->invoices()->sole()->number)->toBe('2027-0002')->and($second->deposit?->number)->toBe('DG-2027-0002');
    post("/hotel/locataires/{$stay->id}/reservation/annuler")->assertSessionHas('error');
});

it('note l’argent rendu quand la réservation annulée était déjà payée', function () {
    $stay = reserver();
    payer($stay, 45_000);
    app(ReceiveDeposit::class)->handle($stay);
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('reservation.loyer_recu_cents', 45_000));

    post("/hotel/locataires/{$stay->id}/reservation/annuler", ['comment' => 'transfer'])->assertRedirect('/hotel');

    expect(Refund::orderBy('id')->get()->map(fn (Refund $rendu): array => [$rendu->reason, $rendu->amount_cents, $rendu->method])->all())
        ->toBe([[Refund::TROP_PERCU, 45_000, PaymentMethod::Transfer], [Refund::CAUTION, 30_000, PaymentMethod::Cash]])
        ->and($stay->refresh()->credit())->toBe(0)
        ->and($stay->payments()->valid()->count())->toBe(1);
});

it('refuse une date passée ou trop lointaine, et une réservation « déjà là »', function (string $date) {
    expect(fn () => reserver($date))->toThrow(HotelRuleException::class, 'réserve')->and(Stay::count())->toBe(0);
})->with(['2027-01-01', '2027-06-01']);

it('n’accepte pas « déjà là » dans le formulaire', function () {
    Room::factory()->create(['number' => '3']);
    post('/hotel/reserver', [...formulaireReservation('3'), 'deja_la' => true])->assertSessionHasErrors('deja_la');
});

it('corrige le nom et la caution avant l’arrivée, sous les mêmes numéros', function () {
    $stay = reserver();
    app(CorrectTenant::class)->handle($stay, 'Léa', 'Martinet', null, 25_000, null);

    expect($stay->invoices()->sole()->print_data['locataire'] ?? null)->toBe('Léa Martinet')
        ->and(Deposit::sole()->print_data)->toMatchArray(['numero' => 'DG-2027-0001', 'locataire' => 'Léa Martinet', 'montant' => "250,00\u{00A0}€", 'recu_le' => null]);
});

it('prévient le jour de l’arrivée, puis si personne n’est venu', function () {
    $stay = reserver();
    $titres = function (string $jour): array {
        travelTo("{$jour} 08:00:00 UTC");
        app(GenerateAlerts::class)->handle();

        return Alert::where('type', 'hotel.arrivee')->whereNull('read_at')->get()->map(fn (Alert $alerte): string => $alerte->data['titre'])->all();
    };

    expect($titres('2027-01-05'))->toBe([])
        ->and($titres('2027-01-06'))->toBe(['Léa M. arrive aujourd’hui'])
        ->and($titres('2027-01-08'))->toBe(['Léa M. devait arriver le 6 janv.']);
    post("/hotel/locataires/{$stay->id}/reservation/annuler");
    expect($titres('2027-01-08'))->toBe([]);
});

it('garde la pièce d’identité donnée à l’arrivée, et l’efface si la réservation est annulée', function () {
    $stay = reserver('2027-01-02');
    payer($stay, 45_000);
    app(ReceiveDeposit::class)->handle($stay);
    post("/hotel/locataires/{$stay->id}/reservation/entrer", ['identite' => UploadedFile::fake()->image('cni.jpg', 800, 500)])->assertSessionHasNoErrors();
    expect(Document::where('type', 'identite')->count())->toBe(1);

    Room::factory()->create(['number' => '7']);
    post('/hotel/reserver', [...formulaireReservation('7'), 'prenom' => 'Paul', 'identite' => UploadedFile::fake()->image('cni.jpg', 800, 500)])->assertSessionHasNoErrors();
    $paul = Stay::where('status', StayStatus::Planned)->sole();
    expect(Document::where('type', 'identite')->count())->toBe(2);
    post("/hotel/locataires/{$paul->id}/reservation/annuler");
    expect(Document::where('type', 'identite')->count())->toBe(1);
});
