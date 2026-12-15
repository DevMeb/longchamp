<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

// Plan de tests, section J, n° 46 : aucun défilement horizontal sur un téléphone.
// 375 px : largeur la plus étroite demandée par la spec (§ UX / UI de la V1).
// Chaque nouvel écran s'ajoute à la liste.

uses(RefreshDatabase::class);

it('tient dans la largeur d’un téléphone, sans défilement horizontal', function (string $adresse, bool $connecte, int $largeur) {
    if ($connecte) {
        actingAs(User::factory()->patron()->create());
    }

    $page = visit($adresse)->resize($largeur, 844)->waitForEvent('networkidle');

    expect($page->script('document.documentElement.scrollWidth'))->toBeLessThanOrEqual($largeur);
})->with([
    'connexion' => ['/login', false],
    'accueil' => ['/hotel', true],
    'factures' => ['/hotel/factures', true],
    'locataires' => ['/hotel/locataires', true],
    'chambres' => ['/hotel/chambres', true],
    'page introuvable' => ['/nulle-part', false],
])->with([375, 390]);
