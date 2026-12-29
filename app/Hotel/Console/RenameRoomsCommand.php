<?php

namespace App\Hotel\Console;

use App\Hotel\Actions\RenameRooms;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/** Lancée à la main par Mehdi : le patron ne change pas les numéros. Sans --enregistrer : contrôle seul. */
#[Description('Change le numéro de chambres, même louées, ex. 1=RDC 2=1 (sans --enregistrer : contrôle seulement)')]
#[Signature('chambres:renommer {renommages* : ancien=nouveau, dans l’ordre} {--enregistrer : écrit en base}')]
class RenameRoomsCommand extends Command
{
    public function handle(RenameRooms $renameRooms): int
    {
        $renommages = [];
        foreach ((array) $this->argument('renommages') as $texte) {
            $morceaux = array_map(trim(...), explode('=', (string) $texte));
            if (count($morceaux) !== 2) {
                $this->error("« {$texte} » : écrire ancien=nouveau. Rien n’a été enregistré.");

                return self::FAILURE;
            }
            $renommages[] = [$morceaux[0], $morceaux[1]];
        }

        $enregistrer = (bool) $this->option('enregistrer');
        try {
            ['chambres' => $chambres, 'factures' => $factures] = $renameRooms->handle($renommages, $enregistrer);
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage().' Rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->table(['Ancien', 'Nouveau', 'Zone', 'Louée'], array_map(fn (array $c): array => [$c['ancien'], $c['nouveau'], $c['zone'], $c['louee'] ? 'oui' : ''], $chambres));
        $this->line('Factures au nouveau numéro de chambre : '.(implode(', ', $factures) ?: 'aucune').'.');
        $this->info($enregistrer ? 'Chambres renommées : '.count($chambres).'.' : 'Rien n’a été enregistré : relancer avec --enregistrer.');

        return self::SUCCESS;
    }
}
