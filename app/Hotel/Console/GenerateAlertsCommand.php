<?php

namespace App\Hotel\Console;

use App\Hotel\Actions\GenerateAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Met à jour les alertes de l’hôtel (chaque nuit ; relançable sans doublon)')]
#[Signature('hotel:alertes')]
class GenerateAlertsCommand extends Command
{
    public function handle(GenerateAlerts $generateAlerts): int
    {
        $this->info('Alertes créées : '.$generateAlerts->handle().'.');

        return self::SUCCESS;
    }
}
