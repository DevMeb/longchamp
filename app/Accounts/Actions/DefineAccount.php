<?php

namespace App\Accounts\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée un compte, ou change son mot de passe et son rôle. Toutes ses connexions ouvertes sont
 * coupées (téléphone perdu, mot de passe oublié) : sessions et « rester connecté ».
 */
class DefineAccount
{
    public function handle(string $email, string $name, string $password, string $role): User
    {
        return DB::transaction(function () use ($email, $name, $password, $role): User {
            $user = User::firstOrNew(['email' => $email]);
            $user->name = $name;
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
            $user->syncRoles([$role]);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $user->id)->delete();
            }

            return $user;
        });
    }
}
