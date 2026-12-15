<?php

/*
 * Brique admin (retirée des sites vitrines par scripts/retirer-admin.sh).
 * Deux comptes aux mêmes droits : celui de Mehdi (ADMIN_*) et, facultatif, celui du client (CLIENT_*).
 * Créés par Database\Seeders\AdminUserSeeder.
 */
$accounts = [[
    'name' => env('ADMIN_NAME', 'Administrateur'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
]];

if (filled(env('CLIENT_EMAIL'))) {
    $accounts[] = [
        'name' => env('CLIENT_NAME', 'Client'),
        'email' => env('CLIENT_EMAIL'),
        'password' => env('CLIENT_PASSWORD'),
    ];
}

return [
    'accounts' => $accounts,
];
