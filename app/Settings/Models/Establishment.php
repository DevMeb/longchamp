<?php

namespace App\Settings\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglages de l'établissement : une seule ligne. Les vraies valeurs se saisissent par la commande
 * etablissement:definir, jamais dans le code.
 */
#[Table('settings')]
#[Fillable(['legal_name', 'name', 'address', 'phone', 'email', 'rcs', 'siret', 'iban', 'bic', 'vat_notice', 'signature_path', 'stamp_path', 'invoice_lead_days', 'caf_late_day'])]
class Establishment extends Model
{
    /** Informations sans lesquelles une facture ne doit pas partir. */
    public const array OBLIGATOIRES = [
        'legal_name' => 'Raison sociale',
        'name' => 'Nom commercial',
        'address' => 'Adresse complète',
        'siret' => 'SIRET',
        'iban' => 'IBAN',
        'vat_notice' => 'Mention TVA (voir avec le comptable)',
    ];

    public static function current(): self
    {
        $reglages = self::query()->first();
        if ($reglages !== null) {
            return $reglages;
        }

        // refresh : valeurs par défaut de la base (délais)
        return self::query()->create()->refresh();
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_values(array_filter(
            self::OBLIGATOIRES,
            fn (string $libelle, string $champ): bool => blank($this->getAttribute($champ)),
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
