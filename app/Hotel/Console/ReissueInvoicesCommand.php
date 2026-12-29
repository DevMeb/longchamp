<?php

namespace App\Hotel\Console;

use App\Hotel\Actions\ReissueInvoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Lancée à la main par Mehdi, une fois, après la mise en ligne du nouveau format. */
#[Description('Réédite les factures à l’ancien format (même numéro, ancien PDF gardé) ; contrôle seul sans --enregistrer')]
#[Signature('hotel:factures-reediter {--enregistrer : réédite vraiment}')]
class ReissueInvoicesCommand extends Command
{
    public function handle(ReissueInvoices $reissueInvoices): int
    {
        $factures = $reissueInvoices->pending();
        if (! $this->option('enregistrer')) {
            $this->info($factures->count().' facture(s) à rééditer : '.($factures->implode('number', ', ') ?: 'aucune').'. Rien n’a été enregistré.');

            return self::SUCCESS;
        }

        foreach ($factures as $facture) {
            $reissueInvoices->handle($facture);
        }
        $this->info("Factures rééditées : {$factures->count()}.");

        return self::SUCCESS;
    }
}
