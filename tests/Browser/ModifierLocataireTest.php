<?php

use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

// Parcours autour d'un locataire présent : modifier sa fiche, prévoir son départ, le retrouver, se tromper.

uses(RefreshDatabase::class);

beforeEach(function () {
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function lea(): Stay
{
    return entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
}

it('change le loyer pour la prochaine facture, puis la chambre', function (string $appareil) {
    $stay = lea();
    Room::factory()->create(['number' => '12', 'price_single_cents' => 43_000]);

    ouvrir("/hotel/locataires/{$stay->id}/loyer", $appareil)
        ->fill('loyer', '470')
        ->press('Enregistrer')
        ->click('summary:has-text("Son loyer")')
        ->assertSee('À partir du')
        ->assertSee('470')
        ->navigate("/hotel/locataires/{$stay->id}/chambre")
        ->click('label:has-text("Chambre 12")')
        ->assertValue('input[name="loyer"]', '430')
        ->press('Enregistrer')
        ->assertSee('Chambre 12')
        ->assertNoJavaScriptErrors();

    expect($stay->refresh()->currentOccupation?->room->number)->toBe('12');
})->with('appareils');

it('garde le tuteur et refuse une adresse e-mail fausse', function (string $appareil) {
    $stay = lea();

    ouvrir("/hotel/locataires/{$stay->id}/tuteur", $appareil)
        ->fill('nom', 'UDAF Fictive')
        ->press('Ajouter une adresse')
        ->fill('email-0', 'pas-une-adresse')
        ->press('Enregistrer')
        ->assertVisible('[role="alert"]')
        ->fill('email-0', 'referente@udaf.test')
        ->press('Enregistrer')
        ->assertSee('Tuteur enregistré.')
        ->assertNoJavaScriptErrors();

    expect($stay->refresh()->recipients()->sole()->email)->toBe('referente@udaf.test');
})->with('appareils');

it('reprend en un appui le tuteur d’un autre locataire, puis en change', function (string $appareil) {
    app(SetGuardian::class)->handle(entrer(), 'UDAF Fictive', '01 00 00 00 00', [['nom' => 'Mme A', 'email' => 'a@udaf.test'], ['nom' => 'M. B', 'email' => 'b@udaf.test']]);
    app(SetGuardian::class)->handle(entrer(), 'Mandataire Fictif', null, [['nom' => 'M. C', 'email' => 'c@mandataire.test']]);
    $stay = lea();

    $page = ouvrir("/hotel/locataires/{$stay->id}/tuteur", $appareil)->assertSee('Choisir un tuteur déjà connu');
    $page->click('button:has-text("UDAF Fictive")')
        ->assertValue('nom', 'UDAF Fictive')->assertValue('telephone', '01 00 00 00 00')->assertValue('email-1', 'b@udaf.test')
        ->assertSee('Gardez seulement les adresses');
    $page->press('Enregistrer')->assertSee('Tuteur enregistré.');
    expect($stay->refresh()->guardian?->name)->toBe('UDAF Fictive')->and($stay->recipients()->pluck('email')->all())->toBe(['a@udaf.test', 'b@udaf.test']);

    ouvrir("/hotel/locataires/{$stay->id}/tuteur", $appareil)
        ->click('button:has-text("Choisir un autre tuteur déjà connu")')
        ->click('button:has-text("Mandataire Fictif")')
        ->assertValue('email-0', 'c@mandataire.test')
        ->click('button:has-text("Choisir un autre tuteur déjà connu")')
        ->assertVisible('button:has-text("UDAF Fictive")')
        ->click('button:has-text("UDAF Fictive")')->click('button:has-text("Choisir un autre tuteur déjà connu")')->click('button:has-text("Mandataire Fictif")')
        ->press('Enregistrer')->assertSee('Tuteur enregistré.')->assertNoJavaScriptErrors();
    expect($stay->refresh()->guardian?->name)->toBe('Mandataire Fictif')->and($stay->recipients()->pluck('email')->all())->toBe(['c@mandataire.test']);
})->with('appareils');

it('note un départ prévu, puis l’annule', function (string $appareil) {
    $stay = lea();

    ouvrir("/hotel/locataires/{$stay->id}/sortir", $appareil)
        ->click('label:has-text("Une autre date")')
        ->fill('date', now()->addDays(10)->toDateString())
        ->assertSee('garde sa chambre')
        ->press('Noter ce départ')
        ->assertSee('Départ prévu le')
        ->click('button:has-text("Léa reste")')
        ->assertSee('Départ annulé.')
        ->assertNoJavaScriptErrors();

    expect($stay->refresh()->status)->toBe(StayStatus::Active)->and($stay->planned_end_date)->toBeNull();
})->with('appareils');

it('retrouve un locataire par son nom de famille', function (string $appareil) {
    lea();
    entrer(person: Person::factory()->create(['first_name' => 'Karim', 'last_name' => 'Bertin']));

    ouvrir('/hotel/locataires', $appareil)
        ->assertSee('BERTIN Karim')
        ->fill('input[type="search"]', 'mart')
        ->assertSee('MARTIN Léa')
        ->assertDontSee('BERTIN Karim')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('refuse un montant nul et n’encaisse qu’une fois un double appui', function (string $appareil) {
    $stay = lea();
    $avant = Payment::count();

    $page = ouvrir("/hotel/encaisser?locataire={$stay->id}", $appareil)
        ->fill('montant', '0')
        ->press('Enregistrer')
        ->assertVisible('[role="alert"]');
    expect(Payment::count())->toBe($avant);

    $page->fill('montant', '50');
    $page->script('const b = document.querySelector("button[type=submit]"); b.click(); b.click();');
    $page->assertSee('C\'est noté !')->assertNoJavaScriptErrors();
    expect(Payment::count())->toBe($avant + 1);
})->with('appareils');

it('corrige un nom mal écrit, puis annule une entrée faite par erreur', function (string $appareil) {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martn']));

    ouvrir("/hotel/entrer/{$stay->id}/termine", $appareil)
        ->click('a:has-text("Je me suis trompé")')
        ->fill('nom', 'Martin')
        ->press('Enregistrer')
        ->assertSee('Fiche corrigée.')
        ->assertSee('Léa Martin')
        ->click('summary:has-text("Modifier")')
        ->click('a:has-text("Corriger une erreur")')
        ->click('button:has-text("Annuler cette entrée")')
        ->click('button:has-text("Oui, annuler l")')
        ->assertSee('la chambre est libre')
        ->assertNoJavaScriptErrors();

    expect($stay->refresh()->status)->toBe(StayStatus::Cancelled);
})->with('appareils');

it('note un versement de la CAF à la date où il est arrivé', function (string $appareil) {
    $stay = entrer(arrivee: now()->subDays(5)->toDateString(), caf: CafStatus::PaidToHotel);
    $hier = now()->subDay()->toDateString();

    ouvrir("/hotel/caf?locataire={$stay->id}", $appareil)
        ->fill('montant', '280')
        ->click('label:has-text("Une autre date")')
        ->fill('input[type="date"]', $hier)
        ->press('Enregistrer')
        ->assertSee('La CAF a versé')
        ->assertNoJavaScriptErrors();

    expect(Payment::latest('id')->firstOrFail()->received_on->toDateString())->toBe($hier);
})->with('appareils');

it('corrige le montant de la CAF, et la facture déjà faite suit', function (string $appareil) {
    $aujourdhui = HotelCalendar::today();
    $stay = app(ResumeStay::class)->handle(
        Room::factory()->create(), Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), 1, 76_000,
        $aujourdhui->subMonths(6), $aujourdhui->subDays(10)->day, CafStatus::PaidToHotel, 43_200, usualCafCents: 35_100, openingCafDueCents: 35_100,
    );
    $facture = $stay->invoices()->sole();

    $page = ouvrir("/hotel/locataires/{$stay->id}/caf", $appareil)
        ->assertSee('dus avant l\'appli')
        ->fill('montant', '317')
        ->assertValue('solde_caf', '317');
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->press('Enregistrer')->assertSee("Facture {$facture->number} mise à jour")->assertNoJavaScriptErrors();

    expect($facture->refresh()->print_data)->toMatchArray(['version' => 2, 'a_payer' => "115,00\u{00A0}€"]);
})->with('appareils');
