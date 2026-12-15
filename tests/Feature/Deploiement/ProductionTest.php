<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;
use function Pest\Laravel\seed;

// Règle du projet : jamais de seeder en production (l'ancienne application recréait des locataires
// à chaque déploiement). Trois verrous : deploy.sh, la commande, le seeder lui-même.

uses(RefreshDatabase::class);

afterEach(function () {
    SeedCommand::prohibit(false);
    DB::prohibitDestructiveCommands(false);
});

it('ne lance aucun seeder depuis les fichiers de déploiement', function (string $fichier) {
    $code = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents(base_path($fichier)));

    expect($code)->not->toContain('db:seed')
        ->and($code)->not->toContain('--seed')
        ->and($code)->not->toContain('migrate:fresh');
})->with(['deploy.sh', 'docker/php/Dockerfile', 'docker-compose.prod.yml', '.github/workflows/deploy.yml']);

it('interdit les seeders et les commandes destructrices en production, même forcés', function (string $commande) {
    app()->detectEnvironment(fn () => 'production');
    new AppServiceProvider(app())->boot();

    artisan($commande, ['--force' => true])->assertFailed();
    expect(User::count())->toBe(0);
})->with(['db:seed', 'migrate:fresh']);

it('a un seeder qui refuse lui-même de tourner en production', function () {
    app()->detectEnvironment(fn () => 'production');

    app()->make(DatabaseSeeder::class)->run();
})->throws(RuntimeException::class);

it('crée en local un compte fictif utilisable', function () {
    seed();

    expect(User::sole()->can('hotel.acceder'))->toBeTrue()
        ->and(User::sole()->email)->toEndWith('.test');
});
