<?php

namespace App\Accounts\Console;

use App\Accounts\Actions\DefineAccount;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Lancée à la main par Mehdi (aucun écran, aucun mot de passe dans le .env ni dans l'historique) :
 * première création du compte du patron, puis « mot de passe oublié ».
 */
#[Description('Crée un compte, ou change son mot de passe (demandé au clavier, jamais affiché)')]
#[Signature('compte:definir {email : adresse e-mail de connexion} {--nom= : nom affiché, obligatoire à la création} {--role=patron : rôle de config/roles.php}')]
class DefineAccountCommand extends Command
{
    public const int LONGUEUR_MINIMALE = 14;

    public function handle(DefineAccount $defineAccount): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $role = (string) $this->option('role');
        $existant = User::firstWhere('email', $email);
        $nom = (string) ($this->option('nom') ?: $existant?->name);

        if (! array_key_exists($role, (array) config('roles'))) {
            $this->error("Rôle inconnu : {$role} (voir config/roles.php).");

            return self::FAILURE;
        }
        if ($nom === '') {
            $this->error('Ce compte n’existe pas encore : ajouter --nom="…" pour le créer.');

            return self::FAILURE;
        }

        $motDePasse = (string) $this->secret('Mot de passe (au moins '.self::LONGUEUR_MINIMALE.' caractères)');
        $confirmation = (string) $this->secret('Encore une fois');

        // Mot de passe seul, sans second facteur : long, avec majuscule, minuscule et chiffre
        $validation = Validator::make(
            ['email' => $email, 'password' => $motDePasse, 'password_confirmation' => $confirmation],
            [
                'email' => ['required', 'email'],
                'password' => ['required', 'confirmed', Password::min(self::LONGUEUR_MINIMALE)->mixedCase()->numbers()],
            ],
            attributes: ['email' => 'adresse e-mail', 'password' => 'mot de passe'],
        );
        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        $defineAccount->handle($email, $nom, $motDePasse, $role);
        $this->info($existant
            ? "Mot de passe changé pour {$email}. Ses appareils sont déconnectés."
            : "Compte créé pour {$email} (rôle {$role}).");

        return self::SUCCESS;
    }
}
