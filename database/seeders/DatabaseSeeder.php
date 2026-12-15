<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Lancé à chaque déploiement (`db:seed --force`) : n'appeler que des seeders idempotents.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Seeders du projet, ex. : $this->call(ContenuSeeder::class);
        $this->call(AdminUserSeeder::class); // @admin
    }
}
