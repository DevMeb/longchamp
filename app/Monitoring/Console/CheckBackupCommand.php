<?php

namespace App\Monitoring\Console;

use App\Settings\Models\Establishment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Échoue si la dernière sauvegarde de nuit a plus de 26 heures')]
#[Signature('sauvegarde:verifier')]
class CheckBackupCommand extends Command
{
    public const int HEURES = 26;

    public function handle(): int
    {
        $derniere = Establishment::current()->last_backup_at;
        if ($derniere === null || $derniere->lt(now()->subHours(self::HEURES))) {
            $this->error('Dernière sauvegarde : '.($derniere === null ? 'aucune' : $derniere->toDateTimeString().' UTC').'.');

            return self::FAILURE;
        }
        $this->info('Sauvegarde récente.');

        return self::SUCCESS;
    }
}
