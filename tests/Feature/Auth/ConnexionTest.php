<?php

use App\Auth\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

uses(RefreshDatabase::class);

const CODE_VALIDE = 'Cheval-Bleu-Tranquille-42';

beforeEach(function () {
    User::factory()->patron()->create(['email' => 'patron@example.test', 'password' => CODE_VALIDE]);
});

/** @return array{email: string, password: string} */
function codes(string $motDePasse = CODE_VALIDE, string $email = 'patron@example.test'): array
{
    return ['email' => $email, 'password' => $motDePasse];
}

it('affiche la page de connexion', function () {
    get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
});

it('connecte avec les bons codes, ouvre l’hôtel et note la date de connexion', function () {
    post('/login', codes())->assertRedirect('/hotel');

    assertAuthenticatedAs(User::sole());
    expect(User::sole()->last_login_at)->not->toBeNull();
});

it('accepte un e-mail saisi avec des majuscules ou des espaces (clavier de téléphone)', function () {
    post('/login', codes(email: ' Patron@Example.test '))->assertRedirect('/hotel');
    assertAuthenticated();
});

it('refuse un mauvais mot de passe avec un message simple', function () {
    post('/login', codes('mauvais'))
        ->assertSessionHasErrors(['email' => 'E-mail ou mot de passe incorrect.']);
    assertGuest();
});

it('bloque temporairement après plusieurs mots de passe faux, même avec le bon ensuite', function () {
    for ($i = 0; $i < LoginRequest::ESSAIS_PAR_APPAREIL; $i++) {
        post('/login', codes('mauvais'));
    }

    post('/login', codes())->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Trop d’essais')->toContain('15 minutes');
    assertGuest();

    travel(16)->minutes();
    post('/login', codes())->assertRedirect('/hotel');
});

it('bloque aussi le compte quand les essais viennent d’adresses différentes', function () {
    for ($i = 1; $i <= LoginRequest::ESSAIS_PAR_COMPTE; $i++) {
        withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])->post('/login', codes('mauvais'));
    }

    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/login', codes())
        ->assertSessionHasErrors('email');
    assertGuest();
});

it('garde le téléphone connecté si la case est cochée', function () {
    post('/login', [...codes(), 'remember' => true])->assertCookie(Auth::guard('web')->getRecallerName());
});

it('ne garde pas la connexion si la case est décochée', function () {
    post('/login', codes())->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

it('déconnecte', function () {
    actingAs(User::sole())->post('/logout')->assertRedirect('/login');
    assertGuest();
});

it('renvoie un utilisateur déjà connecté vers l’hôtel', function () {
    actingAs(User::sole())->get('/login')->assertRedirect('/hotel');
});

it('n’a ni inscription ni réinitialisation publique du mot de passe', function () {
    get('/register')->assertNotFound();
    get('/forgot-password')->assertNotFound();
});
