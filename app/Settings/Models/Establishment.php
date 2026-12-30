<?php

namespace App\Settings\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglages de l'établissement : une seule ligne. Les vraies valeurs se saisissent par la commande
 * etablissement:definir, jamais dans le code.
 *
 * @property CarbonImmutable|null $last_backup_at
 */
#[Table('settings')]
#[Fillable(['legal_name', 'name', 'address', 'phone', 'email', 'rcs', 'siret', 'iban', 'bic', 'bank_name', 'vat_notice', 'last_backup_at', 'signature_path', 'stamp_path', 'signatory_name', 'signatory_title', 'invoice_lead_days', 'caf_late_day'])]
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

    /**
     * « RCS MEAUX 123 456 789 » : ville du RCS et SIREN (neuf premiers chiffres du SIRET), quelle que soit la
     * façon dont le RCS a été saisi (« 123 456 789 R.C.S. Meaux », « RCS Meaux B 123456789 », « Meaux »).
     */
    public function registration(): string
    {
        $siren = implode(' ', str_split($this->siren(), 3));
        $ville = trim((string) preg_replace(['/\bR\.?\s?C\.?\s?S\b\.?/iu', '/\bB\b/u', '/\d+/u', '/\s+/u'], ['', '', '', ' '], (string) $this->rcs));

        return $ville === '' ? "SIREN {$siren}" : 'RCS '.mb_strtoupper($ville)." {$siren}";
    }

    public function siren(): string
    {
        return substr((string) preg_replace('/\D/', '', (string) $this->siret), 0, 9);
    }

    /** IBAN par groupes de quatre, comme sur un RIB. */
    public function formattedIban(): string
    {
        return trim(chunk_split(strtoupper((string) preg_replace('/\s+/u', '', (string) $this->iban)), 4, ' '));
    }

    /** Peut-on faire une attestation ? Il faut savoir qui la signe. */
    public function hasSignatory(): bool
    {
        return filled($this->signatory_name) && filled($this->signatory_title);
    }

    /** « Paris », lu après le code postal de l'adresse. Vide si l'adresse n'en a pas. */
    public function city(): string
    {
        return preg_match('/\b\d{5}\s+([^,\d]+)/u', (string) $this->address, $trouve) === 1 ? trim($trouve[1]) : '';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_backup_at' => 'immutable_datetime'];
    }
}
