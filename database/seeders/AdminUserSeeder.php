<?php

namespace Database\Seeders;

use App\Admin\AdminAccounts;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Aligne les comptes admin sur le .env (config/admin.php), seule source de vérité :
 * crée les comptes, applique un changement de mot de passe, et supprime les comptes
 * retirés du .env (vider CLIENT_EMAIL coupe l'accès du client). Lancé à chaque déploiement :
 * un compte absent ou un mot de passe faible en production fait échouer le déploiement.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $problems = AdminAccounts::problems(app()->environment('production'));
        if ($problems !== []) {
            throw new \RuntimeException(implode(' ', $problems));
        }

        $emails = [];
        foreach (AdminAccounts::all() as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);
            $user->name = $account['name'];
            if (! $user->exists || ! Hash::check($account['password'], $user->password)) {
                $user->password = $account['password'];
            }
            $user->save();
            $emails[] = $account['email'];
        }

        User::whereNotIn('email', $emails)->delete();
    }
}
