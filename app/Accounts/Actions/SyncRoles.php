<?php

namespace App\Accounts\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Aligne les rôles et permissions de la base sur config/roles.php. Relançable sans risque.
 * Un rôle ou une permission retiré de la configuration est supprimé : l'accès correspondant est coupé.
 */
class SyncRoles
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function handle(): void
    {
        /** @var array<string, list<string>> $roles */
        $roles = config('roles');

        $this->registrar->forgetCachedPermissions();

        DB::transaction(function () use ($roles): void {
            $permissions = array_values(array_unique(Arr::flatten($roles)));

            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission);
            }
            foreach ($roles as $nom => $permissionsDuRole) {
                Role::findOrCreate($nom)->syncPermissions($permissionsDuRole);
            }

            Role::whereNotIn('name', array_keys($roles))->get()->each->delete();
            Permission::whereNotIn('name', $permissions)->get()->each->delete();
        });

        $this->registrar->forgetCachedPermissions();
    }
}
