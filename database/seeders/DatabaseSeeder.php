<?php

namespace Database\Seeders;

use App\Accounts\Actions\DefineAccount;
use App\Accounts\Actions\SyncRoles;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Données FICTIVES de développement (`make fresh`). Jamais lancé en production, et jamais de donnée
 * réelle ici : ni locataire, ni loyer, ni chambre de l'hôtel.
 */
class DatabaseSeeder extends Seeder
{
    public const string EMAIL = 'patron@longchamp.test';

    public const string MOT_DE_PASSE = 'Compte-Fictif-2027';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeders interdits en production.');
        }

        app(SyncRoles::class)->handle();
        app(DefineAccount::class)->handle(self::EMAIL, 'Patron Fictif', self::MOT_DE_PASSE, 'patron');
        $this->call(HotelDemoSeeder::class);

        $this->command->info('Compte fictif : '.self::EMAIL.' / '.self::MOT_DE_PASSE);
    }
}
