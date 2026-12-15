<?php

namespace App\Numbering\Actions;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Numérotation sans trou ni doublon : « 2027-0001 », « R-2027-0001 ». À appeler dans la transaction qui
 * enregistre la pièce : la ligne de la suite reste verrouillée jusqu'à la fin, et une pièce qui échoue
 * rend son numéro (pas de trou).
 */
class TakeNextNumber
{
    public function handle(string $type, int $year, string $prefix = ''): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Un numéro se prend dans la transaction qui enregistre la pièce.');
        }

        // Une seule instruction crée la suite ou l'incrémente, en prenant tout de suite le verrou exclusif.
        // « Insérer si absent, puis verrouiller » bloquerait mutuellement deux pièces créées ensemble
        // (tests/Manual/numerotation-simultanee.php).
        DB::table('number_sequences')->upsert(
            [['type' => $type, 'period' => (string) $year, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]],
            ['type', 'period'],
            ['last_number' => DB::raw('number_sequences.last_number + 1'), 'updated_at'],
        );
        $numero = (int) DB::table('number_sequences')->where(['type' => $type, 'period' => (string) $year])->value('last_number');

        return $prefix.$year.'-'.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }
}
