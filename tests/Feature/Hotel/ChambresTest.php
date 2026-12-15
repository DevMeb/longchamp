<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

beforeEach(function () {
    actingAs(User::factory()->patron()->create());
    travelTo('2026-12-18 10:00:00 UTC');
});

/** Chambre 13 des maquettes : proposée à 750 €, louée 650 € à Brigitte, avant elle à Jean pour 600 €. */
function chambreTreize(): Room
{
    $room = Room::factory()->inZone(ZoneCode::SecondFloor)->create([
        'number' => '13', 'private_wc' => true, 'price_single_cents' => 75_000, 'price_double_cents' => 82_000,
    ]);
    Stay::factory()->for(Person::factory()->state(['first_name' => 'Jean', 'last_name' => 'Petit']))
        ->inRoom($room, 60_000, '2025-03-01', '2026-01-31')->create();
    Stay::factory()->for(Person::factory()->state(['first_name' => 'Brigitte', 'last_name' => 'vidal']))
        ->inRoom($room, 65_000, '2026-02-03')->create();

    return $room;
}

it('range les chambres par étage, dans l’ordre des numéros', function (string $adresse) {
    Room::factory()->inZone(ZoneCode::SecondFloor)->createMany([['number' => '10'], ['number' => '9']]);
    Room::factory()->inZone(ZoneCode::GroundFloor)->create(['number' => '1']);

    actingAs(User::sole())->get($adresse)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('zones', 2)
        ->where('zones.0.nom', 'Rez-de-chaussée')
        ->where('zones.1.chambres.0.numero', '9')
        ->where('zones.1.chambres.1.numero', '10'));
})->with(['/hotel', '/hotel/chambres']);

it('affiche l’occupant par son prénom et une initiale, sans envoyer son nom complet', function () {
    chambreTreize();

    actingAs(User::sole())->get('/hotel')
        ->assertInertia(fn (Assert $page) => $page->where('zones.0.chambres.0.occupant.nom', 'Brigitte V.'))
        ->assertDontSee('vidal');
});

it('montre une chambre libre quand le séjour est terminé', function () {
    $room = Room::factory()->create();
    Stay::factory()->inRoom($room, 45_000, '2026-01-01', '2026-06-30')->create();

    actingAs(User::sole())->get('/hotel/chambres')
        ->assertInertia(fn (Assert $page) => $page->where('zones.0.chambres.0.occupant', null));
});

it('affiche dans l’ancienne chambre le loyer d’avant le changement', function () {
    [$ancienne, $nouvelle] = Room::factory()->count(2)->sequence(['number' => '8'], ['number' => '9'])->create();
    $stay = Stay::factory()->inRoom($ancienne, 45_000, '2026-05-01')->create();
    $stay->occupations()->update(['to_date' => '2026-09-01']);
    $stay->occupations()->create(['room_id' => $nouvelle->id, 'from_date' => '2026-09-01']);
    $stay->rents()->create(['amount_cents' => 52_000, 'unit' => 'month', 'effective_from' => '2026-09-01']);

    actingAs(User::sole())->get('/hotel/chambres/8')->assertInertia(fn (Assert $page) => $page
        ->where('chambre.occupant', null)
        ->where('historique.0.loyer_cents', 45_000));
    actingAs(User::sole())->get('/hotel/chambres/9')
        ->assertInertia(fn (Assert $page) => $page->where('chambre.occupant.loyer_cents', 52_000));
});

it('affiche le loyer en vigueur aujourd’hui, pas celui prévu plus tard', function () {
    $room = chambreTreize();
    $room->currentOccupation?->stay->rents()->createMany([
        ['amount_cents' => 67_000, 'unit' => 'month', 'effective_from' => '2026-12-18'],
        ['amount_cents' => 70_000, 'unit' => 'month', 'effective_from' => '2026-12-19'],
    ]);

    actingAs(User::sole())->get('/hotel/chambres/13')
        ->assertInertia(fn (Assert $page) => $page->where('chambre.occupant.loyer_cents', 67_000));
});

it('ouvre le carnet d’une chambre : occupant, prix proposé et anciens locataires', function () {
    chambreTreize();

    actingAs(User::sole())->get('/hotel/chambres/13')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Hotel/Chambre')
        ->where('chambre.zone', '2e étage')
        ->where('chambre.equipement', 'WC dans la chambre')
        ->where('chambre.prix_seul_cents', 75_000)
        ->where('chambre.occupant.nom', 'Brigitte V.')
        ->where('chambre.occupant.loyer_cents', 65_000)
        ->where('chambre.occupant.depuis', '3 févr. 2026')
        ->where('historique.0.nom', 'Jean P.')
        ->where('historique.0.periode', 'mars 2025 → janv. 2026')
        ->where('historique.0.loyer_cents', 60_000));
});

it('répond 404 pour une chambre inconnue', function () {
    actingAs(User::sole())->get('/hotel/chambres/99')->assertNotFound();
});

it('change le prix proposé sans toucher au loyer de l’occupant, et le note dans le journal', function () {
    $room = chambreTreize();

    actingAs(User::sole())->put('/hotel/chambres/13/prix', ['prix_seul' => '760,50', 'prix_deux' => ''])
        ->assertRedirect('/hotel/chambres/13')
        ->assertSessionHas('success');

    $room->refresh();
    expect($room->price_single_cents)->toBe(76_050)
        ->and($room->price_double_cents)->toBeNull()
        ->and($room->currentOccupation?->stay->rents->pluck('amount_cents')->all())->toBe([65_000]);

    $ligne = ActivityEntry::sole();
    expect($ligne->action)->toBe('hotel.chambre.prix')
        ->and($ligne->user_id)->toBe(User::sole()->id)
        ->and($ligne->subject_type)->toBe('hotel.chambre')
        // toEqual : MySQL range les clés JSON dans son propre ordre
        ->and($ligne->before)->toEqual(['price_single_cents' => 75_000, 'price_double_cents' => 82_000])
        ->and($ligne->after)->toEqual(['price_single_cents' => 76_050, 'price_double_cents' => null]);
});

it('n’écrit rien dans le journal si le prix est identique', function () {
    chambreTreize();

    actingAs(User::sole())->put('/hotel/chambres/13/prix', ['prix_seul' => '750', 'prix_deux' => '820'])->assertRedirect();

    expect(ActivityEntry::count())->toBe(0);
});

it('ne modifie jamais le numéro, la zone ni les équipements', function () {
    $room = chambreTreize();
    $avant = $room->refresh()->only(['number', 'zone_id', 'private_wc', 'shared_kitchen_wc', 'max_occupants']);

    actingAs(User::sole())->put('/hotel/chambres/13/prix', [
        'prix_seul' => '700', 'number' => '14', 'zone_id' => 1, 'private_wc' => false, 'shared_kitchen_wc' => true, 'max_occupants' => 5,
    ])->assertRedirect();

    expect($room->refresh()->only(array_keys($avant)))->toBe($avant);
});

it('refuse un prix illisible, nul ou démesuré, avec un message simple', function (mixed $prix, string $message) {
    chambreTreize();

    actingAs(User::sole())->put('/hotel/chambres/13/prix', ['prix_seul' => $prix])
        ->assertSessionHasErrors(['prix_seul' => $message]);

    expect(Room::sole()->price_single_cents)->toBe(75_000);
})->with([
    'vide' => ['', 'Écrivez le prix pour 1 personne.'],
    'texte' => ['beaucoup', 'Écrivez un prix, par exemple 450 ou 450,50.'],
    'zéro' => ['0', 'Écrivez un prix, par exemple 450 ou 450,50.'],
    'tableau' => [['1'], 'Écrivez un prix, par exemple 450 ou 450,50.'],
]);

it('refuse un prix de 45 000 € (virgule oubliée)', function () {
    chambreTreize();

    actingAs(User::sole())->put('/hotel/chambres/13/prix', ['prix_seul' => '45050'])->assertSessionHasErrors('prix_seul');
});

it('refuse le changement de prix sans la permission', function () {
    chambreTreize();

    actingAs(User::factory()->create())->put('/hotel/chambres/13/prix', ['prix_seul' => '1'])->assertForbidden();
});
