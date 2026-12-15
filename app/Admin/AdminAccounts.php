<?php

namespace App\Admin;

/**
 * Comptes admin définis par le .env (config/admin.php) : seule source de vérité, aucun écran
 * ne les modifie. Valide les comptes avant toute écriture en base.
 */
class AdminAccounts
{
    public const WEAK_PASSWORDS = ['changeme', 'password', 'motdepasse', 'admin', 'admin123', 'secret', 'azerty', '123456', '12345678'];

    public const MIN_PRODUCTION_LENGTH = 12;

    /** @return list<array{name: string, email: string, password: string}> */
    public static function all(): array
    {
        return config('admin.accounts');
    }

    /** @return list<string> Problèmes bloquants, vide si les comptes sont utilisables. */
    public static function problems(bool $production): array
    {
        $problems = [];

        foreach (self::all() as $index => $account) {
            $prefix = $index === 0 ? 'ADMIN' : 'CLIENT';
            $password = (string) $account['password'];

            if (blank($account['email'])) {
                $problems[] = "{$prefix}_EMAIL doit être défini dans .env.";
            }

            if (blank($password)) {
                $problems[] = "{$prefix}_PASSWORD est vide.";
            } elseif ($production && (mb_strlen($password) < self::MIN_PRODUCTION_LENGTH
                || in_array(mb_strtolower($password), self::WEAK_PASSWORDS, true))) {
                $problems[] = "{$prefix}_PASSWORD est trop faible : au moins ".self::MIN_PRODUCTION_LENGTH.' caractères (ex. openssl rand -base64 24).';
            }
        }

        return $problems;
    }
}
