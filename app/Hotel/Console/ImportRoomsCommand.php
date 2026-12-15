<?php

namespace App\Hotel\Console;

use App\Hotel\Actions\ImportRooms;
use App\Hotel\Actions\RoomFile;
use App\Money\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Saisie des chambres avant la mise en service, lancée à la main. Les valeurs réelles viennent d'un
 * fichier fourni par Mehdi, gardé hors du dépôt, jamais d'un seeder. Sans --enregistrer : contrôle seul.
 */
#[Description('Saisit les chambres depuis un fichier CSV (sans --enregistrer : contrôle seulement)')]
#[Signature('chambres:saisir {fichier=php://stdin : fichier CSV, ou l’entrée standard} {--enregistrer : écrit en base après le contrôle} {--retirer-absentes : retire aussi les chambres jamais louées qui ne sont pas dans le fichier}')]
class ImportRoomsCommand extends Command
{
    public function handle(RoomFile $roomFile, ImportRooms $importRooms): int
    {
        $contenu = @file_get_contents((string) $this->argument('fichier'));
        if ($contenu === false) {
            $this->error('Fichier introuvable : '.$this->argument('fichier'));

            return self::FAILURE;
        }

        ['lignes' => $lignes, 'erreurs' => $erreurs] = $roomFile->parse($contenu);
        $plan = $importRooms->plan($lignes);
        foreach ($plan['refusees'] as $numero) {
            $erreurs[] = "Chambre {$numero} : déjà louée, elle ne se modifie plus ici (la retirer du fichier).";
        }

        if ($erreurs !== []) {
            $this->error('Rien n’a été enregistré :');
            foreach ($erreurs as $erreur) {
                $this->line('  - '.$erreur);
            }

            return self::FAILURE;
        }

        $this->table(['N°', 'Zone', 'WC', 'Partagé', 'Seul', 'À deux', 'Effet'], array_map(fn (array $ligne): array => [
            $ligne['number'],
            $ligne['zone']->label(),
            $ligne['private_wc'] ? 'oui' : '',
            $ligne['shared_kitchen_wc'] ? 'oui' : '',
            Money::format($ligne['price_single_cents']),
            $ligne['price_double_cents'] === null ? '' : Money::format($ligne['price_double_cents']),
            $plan['changements'][$ligne['number']] ?? '',
        ], $lignes));

        $retirer = (bool) $this->option('retirer-absentes');
        if ($plan['absentes'] !== []) {
            $this->warn('Déjà saisies mais absentes du fichier : '.implode(', ', $plan['absentes']).'. '
                .($retirer ? 'Elles sont à retirer.' : 'Elles restent, sauf avec --retirer-absentes.'));
        }
        if ($plan['absentes_louees'] !== []) {
            $this->line('Déjà louées et absentes du fichier, jamais touchées : '.implode(', ', $plan['absentes_louees']).'.');
        }

        if (! $this->option('enregistrer')) {
            $this->info('Chambres correctes : '.count($lignes).'. Rien n’a été enregistré : relancer avec --enregistrer.');

            return self::SUCCESS;
        }

        $importRooms->handle($lignes, $retirer);
        $this->info('Chambres enregistrées : '.count($lignes).'.');

        return self::SUCCESS;
    }
}
