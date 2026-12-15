<?php

namespace App\Hotel\Console;

use App\Hotel\Actions\CreateAllDueInvoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Crée les factures dont l’échéance arrive (chaque nuit ; relançable sans doublon)')]
#[Signature('hotel:factures')]
class CreateDueInvoicesCommand extends Command
{
    public function handle(CreateAllDueInvoices $createAllDueInvoices): int
    {
        ['creees' => $creees, 'erreurs' => $erreurs] = $createAllDueInvoices->handle();
        $this->info("Factures créées : {$creees}.");

        if ($erreurs > 0) {
            $this->error("Séjours en erreur : {$erreurs} (voir les journaux).");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
