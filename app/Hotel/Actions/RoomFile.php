<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Room;
use App\Money\Money;

/**
 * Lit le fichier CSV des chambres (tableur français : séparateur « ; », virgule décimale) :
 *
 *     numero;zone;equipement;prix_seul;prix_deux
 *     101;1er;wc;400;480
 *
 * zone : rdc, 1er, prive, 2e. equipement : wc, partage (cuisine et WC partagés), aucun.
 * prix_deux peut rester vide.
 *
 * @phpstan-type LigneChambre array{number: string, zone: ZoneCode, private_wc: bool, shared_kitchen_wc: bool, price_single_cents: int, price_double_cents: int|null}
 */
class RoomFile
{
    public const array COLONNES = ['numero', 'zone', 'equipement', 'prix_seul', 'prix_deux'];

    /** Numéro de chambre accepté, ici et par RenameRooms. */
    public const string NUMERO = '/^[\pL\d][\pL\d ]{0,9}$/u';

    private const array EQUIPEMENTS = ['wc', 'partage', 'aucun'];

    /** @return array{lignes: list<LigneChambre>, erreurs: list<string>} */
    public function parse(string $contenu): array
    {
        $lignes = [];
        $erreurs = [];
        $vus = [];

        if (! mb_check_encoding($contenu, 'UTF-8')) {
            return ['lignes' => [], 'erreurs' => ['Fichier mal encodé : l’enregistrer en « CSV UTF-8 » dans le tableur.']];
        }

        // Un tableur ajoute une marque invisible (BOM) au début, et des fins de ligne Windows
        $brutes = preg_split('/\R/', (string) preg_replace('/^\x{FEFF}/u', '', $contenu)) ?: [];
        $entete = array_map(trim(...), str_getcsv(array_shift($brutes) ?? '', ';', '"', ''));
        if ($entete !== self::COLONNES) {
            return ['lignes' => [], 'erreurs' => ['Première ligne attendue : '.implode(';', self::COLONNES)]];
        }

        foreach ($brutes as $index => $brute) {
            if (trim($brute, " \t;") === '') {
                continue;
            }
            $ou = 'Ligne '.($index + 2).' : ';
            $champs = array_map(fn (?string $champ): string => trim((string) $champ), str_getcsv($brute, ';', '"', ''));
            if (count($champs) !== count(self::COLONNES)) {
                $erreurs[] = $ou.count(self::COLONNES).' colonnes attendues, '.count($champs).' trouvées.';

                continue;
            }
            [$numero, $zoneTexte, $equipement, $seulTexte, $deuxTexte] = $champs;

            $zone = ZoneCode::tryFrom(mb_strtolower($zoneTexte));
            $equipement = mb_strtolower($equipement);
            $seul = Money::parse($seulTexte);
            $deux = $deuxTexte === '' ? null : Money::parse($deuxTexte);

            $problemes = array_keys(array_filter([
                "numéro « {$numero} » vide ou incorrect (lettres, chiffres, espaces, 10 caractères au plus)" => preg_match(self::NUMERO, $numero) !== 1,
                "numéro « {$numero} » présent deux fois" => isset($vus[$numero]),
                "zone « {$zoneTexte} » inconnue (".implode(', ', array_column(ZoneCode::cases(), 'value')).')' => $zone === null,
                "équipement « {$equipement} » inconnu (".implode(', ', self::EQUIPEMENTS).')' => ! in_array($equipement, self::EQUIPEMENTS, true),
                "prix seul « {$seulTexte} » illisible, nul ou trop élevé" => ! $seul || $seul > Room::PRIX_MAXIMUM_CENTS,
                "prix à deux « {$deuxTexte} » illisible, nul ou trop élevé" => $deuxTexte !== '' && (! $deux || $deux > Room::PRIX_MAXIMUM_CENTS),
            ]));
            $vus[$numero] = true;

            if ($problemes !== [] || $zone === null || $seul === null) {
                array_push($erreurs, ...array_map(fn (string $probleme): string => $ou.$probleme.'.', $problemes));

                continue;
            }

            $lignes[] = [
                'number' => $numero,
                'zone' => $zone,
                'private_wc' => $equipement === 'wc',
                'shared_kitchen_wc' => $equipement === 'partage',
                'price_single_cents' => $seul,
                'price_double_cents' => $deux,
            ];
        }

        if ($lignes === [] && $erreurs === []) {
            $erreurs[] = 'Aucune chambre dans le fichier.';
        }

        return ['lignes' => $lignes, 'erreurs' => $erreurs];
    }
}
