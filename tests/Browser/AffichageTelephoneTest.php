<?php

use App\Models\User;
use Database\Seeders\HotelDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

// Plan de tests, section J, n° 46 : aucun défilement horizontal sur un téléphone.
// 375 px : largeur la plus étroite demandée par la spec (§ UX / UI de la V1).
// Chaque nouvel écran s'ajoute à la liste.

uses(RefreshDatabase::class);

it('tient dans la largeur d’un téléphone, sans défilement horizontal', function (string $adresse, bool $connecte, int $largeur) {
    seed(HotelDemoSeeder::class);
    if ($connecte) {
        actingAs(User::factory()->patron()->create());
    }

    $page = visit($adresse)->resize($largeur, 844)->waitForEvent('networkidle');
    // Étages dépliés : c'est là que les lignes sont les plus larges
    $page->script('document.querySelectorAll("button[aria-expanded]").forEach((b) => b.click())');

    expect($page->script('document.documentElement.scrollWidth'))->toBeLessThanOrEqual($largeur);
})->with([
    'connexion' => ['/login', false],
    'accueil' => ['/hotel', true],
    'factures' => ['/hotel/factures', true],
    'locataires' => ['/hotel/locataires', true],
    'chambres' => ['/hotel/chambres', true],
    'une chambre' => ['/hotel/chambres/13', true],
    'prix proposé' => ['/hotel/chambres/13/prix', true],
    'page introuvable' => ['/nulle-part', false],
])->with([375, 390]);
