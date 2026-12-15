<?php

use App\Models\User;
use Database\Seeders\HotelDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

// Plan de tests, section J, n° 47 (étages repliables), et changement du prix proposé de bout en bout.

uses(RefreshDatabase::class);

beforeEach(function () {
    actingAs(User::factory()->patron()->create());
    seed(HotelDemoSeeder::class);
});

it('garde les étages fermés au départ, les ouvre, les referme et se souvient du dernier', function (string $adresse, string $appareil) {
    ouvrir($adresse, $appareil)
        ->assertSee('2e étage')
        ->assertMissing('a[href="/hotel/chambres/13"]')
        ->click('button:has-text("2e étage")')
        ->assertVisible('a[href="/hotel/chambres/13"]')
        ->click('button:has-text("Privé")')
        ->assertMissing('a[href="/hotel/chambres/13"]')
        ->assertVisible('a[href="/hotel/chambres/7"]')
        ->refresh()
        ->assertVisible('a[href="/hotel/chambres/7"]')
        ->click('button:has-text("Privé")')
        ->assertMissing('a[href="/hotel/chambres/7"]')
        ->assertNoJavaScriptErrors();
})->with(['accueil' => '/hotel', 'chambres' => '/hotel/chambres'])->with('appareils');

it('change le prix proposé depuis l’écran Chambres', function (string $appareil) {
    ouvrir('/hotel/chambres', $appareil)
        ->click('button:has-text("2e étage")')
        ->click('a[href="/hotel/chambres/13"]')
        ->assertPathIs('/hotel/chambres/13')
        ->assertSee('Brigitte V.')
        ->click('a[href="/hotel/chambres/13/prix"]')
        ->assertPathIs('/hotel/chambres/13/prix')
        ->assertVisible('button[type="submit"]')
        ->fill('prix_seul', 'cher')
        ->press('Enregistrer')
        ->assertSee('Écrivez un prix, par exemple 450 ou 450,50.')
        ->fill('prix_seul', '765')
        ->press('Enregistrer')
        ->assertPathIs('/hotel/chambres/13')
        ->assertSee('Prix proposé de la chambre 13 enregistré.')
        ->assertSeeIn('section[aria-labelledby="prix"]', '765')
        ->assertNoJavaScriptErrors();
})->with('appareils');
