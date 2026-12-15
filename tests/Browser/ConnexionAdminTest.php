<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Parcours navigateur : connexion à l'espace d'administration (brique admin ; retiré d'un site
// vitrine par scripts/retirer-admin.sh).

uses(RefreshDatabase::class);

beforeEach(function () {
    User::factory()->create(['email' => 'admin@example.test', 'password' => bcrypt('motdepasse-solide-essai')]);
});

it('connecte un compte valide et ouvre la liste des messages', function (string $appareil) {
    ouvrir('/login', $appareil)
        ->fill('email', 'admin@example.test')
        ->fill('password', 'motdepasse-solide-essai')
        ->press('Se connecter')
        ->assertPathIs('/admin/messages')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('refuse un mauvais mot de passe et reste sur la connexion', function (string $appareil) {
    ouvrir('/login', $appareil)
        ->fill('email', 'admin@example.test')
        ->fill('password', 'mauvais-mot-de-passe')
        ->press('Se connecter')
        ->assertSee('Identifiants incorrects.')
        ->assertPathIs('/login');
})->with('appareils');
