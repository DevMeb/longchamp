<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Parcours navigateur : se connecter, passer d'un onglet à l'autre, se déconnecter.

uses(RefreshDatabase::class);

const CODE_NAVIGATEUR = 'Cheval-Bleu-Tranquille-42';

beforeEach(function () {
    User::factory()->patron()->create(['email' => 'patron@example.test', 'password' => CODE_NAVIGATEUR]);
});

it('connecte le patron, ouvre chaque onglet puis déconnecte', function (string $appareil) {
    ouvrir('/', $appareil)
        ->assertPathIs('/login')
        ->fill('email', 'patron@example.test')
        ->fill('password', CODE_NAVIGATEUR)
        ->press('Entrer')
        ->assertPathIs('/hotel')
        ->assertSeeIn('#contenu h1', 'Bonjour')
        ->click('nav[aria-label="Menu"] >> text=Factures')
        ->assertPathIs('/hotel/factures')
        ->assertSeeIn('#contenu h1', 'Factures')
        ->assertSeeIn('[aria-current="page"]', 'Factures')
        ->click('nav[aria-label="Menu"] >> text=Accueil')
        ->assertPathIs('/hotel')
        ->press('Se déconnecter')
        ->assertPathIs('/login')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('refuse un mauvais mot de passe et reste sur la connexion', function (string $appareil) {
    ouvrir('/login', $appareil)
        ->fill('email', 'patron@example.test')
        ->fill('password', 'mauvais-mot-de-passe')
        ->press('Entrer')
        ->assertSee('E-mail ou mot de passe incorrect.')
        ->assertPathIs('/login');
})->with('appareils');
