<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

it('demande de se connecter avant tout écran', function (string $adresse) {
    get($adresse)->assertRedirect('/login');
})->with(['/hotel', '/hotel/factures', '/hotel/locataires', '/hotel/chambres', '/hotel/chambres/1', '/hotel/chambres/1/prix']);

it('protège toutes les routes du module par la connexion et la permission', function () {
    $routes = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route) => str_starts_with($route->uri(), 'hotel'));

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('auth', 'can:hotel.acceder');
    }
});

it('refuse un compte connecté sans la permission, avec une page en français', function () {
    actingAs(User::factory()->create())->get('/hotel')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('Errors/Erreur')->where('code', 403));
});

it('ouvre l’accueil au patron, avec la date du jour à Paris en français', function () {
    travelTo('2027-01-04 23:30:00 UTC'); // déjà le 5 à Paris

    actingAs(User::factory()->patron()->create())->get('/hotel')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Hotel/Accueil')
            ->where('aujourdhui', 'Mardi 5 janvier')
            ->where('site.name', config('site.name')));
});

it('mène de la racine vers l’hôtel', function () {
    get('/')->assertRedirect('/hotel');
});
