<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

const QUESTION = 'Mot de passe (au moins 14 caractères)';
const CONFIRMATION = 'Encore une fois';

beforeEach(function () {
    artisan('roles:synchroniser')->assertSuccessful();
});

it('crée le compte du patron avec son rôle', function () {
    artisan('compte:definir', ['email' => 'Patron@Example.test', '--nom' => 'Patron Fictif', '--role' => 'patron'])
        ->expectsQuestion(QUESTION, 'Cheval-Bleu-Tranquille-42')
        ->expectsQuestion(CONFIRMATION, 'Cheval-Bleu-Tranquille-42')
        ->assertSuccessful();

    $compte = User::sole();
    expect($compte->email)->toBe('patron@example.test')
        ->and($compte->name)->toBe('Patron Fictif')
        ->and($compte->can('hotel.acceder'))->toBeTrue()
        ->and(Hash::check('Cheval-Bleu-Tranquille-42', $compte->password))->toBeTrue();
});

it('change le mot de passe d’un compte existant et coupe ses connexions ouvertes', function () {
    config(['session.driver' => 'database']);
    $compte = User::factory()->patron()->create(['email' => 'patron@example.test', 'name' => 'Patron Fictif']);
    $jeton = $compte->getRememberToken();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $compte->id, 'payload' => '', 'last_activity' => time()]);

    artisan('compte:definir', ['email' => 'patron@example.test'])
        ->expectsQuestion(QUESTION, 'Nouveau-Chemin-Vert-77')
        ->expectsQuestion(CONFIRMATION, 'Nouveau-Chemin-Vert-77')
        ->assertSuccessful();

    $compte = User::sole();
    expect($compte->name)->toBe('Patron Fictif')
        ->and(Hash::check('Nouveau-Chemin-Vert-77', $compte->password))->toBeTrue()
        ->and($compte->getRememberToken())->not->toBe($jeton)
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('refuse un mot de passe trop court ou trop simple', function (string $faible) {
    artisan('compte:definir', ['email' => 'patron@example.test', '--nom' => 'Patron', '--role' => 'patron'])
        ->expectsQuestion(QUESTION, $faible)
        ->expectsQuestion(CONFIRMATION, $faible)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with(['Court-12', 'quetoutenminuscules', 'SansAucunChiffreIci']);

it('refuse une confirmation différente', function () {
    artisan('compte:definir', ['email' => 'patron@example.test', '--nom' => 'Patron', '--role' => 'patron'])
        ->expectsQuestion(QUESTION, 'Cheval-Bleu-Tranquille-42')
        ->expectsQuestion(CONFIRMATION, 'Cheval-Bleu-Tranquille-43')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuse un rôle inconnu', function () {
    artisan('compte:definir', ['email' => 'x@example.test', '--nom' => 'X', '--role' => 'inconnu'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('garde le rôle du compte quand on change seulement son mot de passe', function () {
    config(['roles' => ['patron' => ['hotel.acceder'], 'serveur' => []]]);
    artisan('roles:synchroniser')->assertSuccessful();
    User::factory()->create(['email' => 'serveur@example.test'])->assignRole('serveur');

    artisan('compte:definir', ['email' => 'serveur@example.test'])
        ->expectsQuestion(QUESTION, 'Nouveau-Chemin-Vert-77')
        ->expectsQuestion(CONFIRMATION, 'Nouveau-Chemin-Vert-77')
        ->assertSuccessful();

    expect(User::sole()->getRoleNames()->all())->toBe(['serveur']);
});

it('exige le rôle à la création', function () {
    artisan('compte:definir', ['email' => 'x@example.test', '--nom' => 'X'])->assertFailed();

    expect(User::count())->toBe(0);
});
