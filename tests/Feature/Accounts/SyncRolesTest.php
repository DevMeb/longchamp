<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

it('crée les rôles et permissions de config/roles.php, sans doublon si on la relance', function () {
    artisan('roles:synchroniser')->assertSuccessful();
    artisan('roles:synchroniser')->assertSuccessful();

    expect(Role::pluck('name')->all())->toBe(['patron'])
        ->and(Role::findByName('patron')->hasPermissionTo('hotel.acceder'))->toBeTrue();
});

it('retire ce qui n’est plus dans la configuration', function () {
    config(['roles' => ['patron' => ['hotel.acceder', 'bar.acceder'], 'serveur' => ['bar.acceder']]]);
    artisan('roles:synchroniser')->assertSuccessful();
    $serveur = User::factory()->create()->assignRole('serveur');
    expect($serveur->can('bar.acceder'))->toBeTrue();

    config(['roles' => ['patron' => ['hotel.acceder']]]);
    artisan('roles:synchroniser')->assertSuccessful();

    expect(Permission::pluck('name')->all())->toBe(['hotel.acceder'])
        ->and(Role::pluck('name')->all())->toBe(['patron'])
        ->and(User::sole()->can('bar.acceder'))->toBeFalse();
});
