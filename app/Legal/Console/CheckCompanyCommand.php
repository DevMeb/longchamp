<?php

namespace App\Legal\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Empêche une mise en ligne avec des mentions légales incomplètes :
 * appelée par deploy.sh, elle échoue si un champ obligatoire est vide.
 */
#[Description('Vérifie que les informations légales obligatoires de l\'entreprise sont renseignées')]
#[Signature('company:check')]
class CheckCompanyCommand extends Command
{
    // Mentions obligatoires (LCEN art. 6) : éditeur et hébergeur, téléphones compris
    public const REQUIRED = ['name', 'legal_form', 'address', 'siret', 'publication_director', 'email', 'phone', 'host.name', 'host.address', 'host.phone'];

    // Exigés en plus pour une société inscrite au RCS (pas pour un entrepreneur individuel)
    public const REQUIRED_FOR_COMPANIES = ['rcs', 'capital'];

    // Éditeur en nom propre (COMPANY_INDIVIDUAL_PUBLISHER) : pas de forme juridique, SIRET, RCS ni capital
    public const REQUIRED_INDIVIDUAL = ['name', 'address', 'publication_director', 'email', 'phone', 'host.name', 'host.address', 'host.phone'];

    private const string SOLE_TRADER = '/\b(EI|EIRL)\b|individuel|micro|auto-?entrepreneur/i';

    public function handle(): int
    {
        if (config('company.individual_publisher')) {
            $required = self::REQUIRED_INDIVIDUAL;
        } else {
            $required = self::REQUIRED;
            if (! preg_match(self::SOLE_TRADER, (string) config('company.legal_form'))) {
                $required = [...$required, ...self::REQUIRED_FOR_COMPANIES];
            }
        }

        $missing = array_values(array_filter(
            $required,
            fn (string $key) => blank(config("company.$key")),
        ));

        if ($missing === []) {
            $this->info('Informations légales complètes.');

            return self::SUCCESS;
        }

        $this->error('Informations légales incomplètes (config/company.php, variables COMPANY_*) :');
        foreach ($missing as $key) {
            $this->line("  - {$key}");
        }

        return self::FAILURE;
    }
}
