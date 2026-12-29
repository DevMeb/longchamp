<?php

namespace App\Settings\Console;

use App\Settings\Models\Establishment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Lancée à la main par Mehdi : en-tête des factures et des reçus, signature et cachet. Entrée garde la
 * valeur actuelle. Les images sont copiées sur le disque privé.
 */
#[Description('Saisit les informations de l’hôtel imprimées sur les factures et les reçus')]
#[Signature('etablissement:definir {--signature= : image de la signature (PNG ou JPEG)} {--cachet= : image du cachet (PNG ou JPEG)}')]
class DefineEstablishmentCommand extends Command
{
    public function handle(): int
    {
        $reglages = Establishment::current();

        $images = [];
        foreach (['signature' => 'signature_path', 'cachet' => 'stamp_path'] as $option => $champ) {
            $fichier = (string) $this->option($option);
            if ($fichier === '') {
                continue;
            }
            $type = is_file($fichier) ? (getimagesize($fichier)[2] ?? null) : null;
            if (! in_array($type, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                $this->error("Image {$option} introuvable ou d’un autre format que PNG / JPEG : {$fichier}");

                return self::FAILURE;
            }
            $images[$champ] = [$fichier, "etablissement/{$option}".image_type_to_extension($type)];
        }

        $champs = [...Establishment::OBLIGATOIRES, 'rcs' => 'RCS (ville et numéro)', 'bic' => 'BIC', 'bank_name' => 'Banque', 'phone' => 'Téléphones', 'email' => 'E-mail'];
        foreach ($champs as $champ => $libelle) {
            $valeur = trim((string) $this->ask($libelle, $reglages->getAttribute($champ)));
            $erreur = match ($champ) {
                'siret' => $valeur !== '' && preg_match('/^\d{14}$/', $this->compact($valeur)) !== 1 ? 'Un SIRET a 14 chiffres.' : null,
                'iban' => $valeur !== '' && ! $this->validIban($valeur) ? 'Cet IBAN est faux : sa clé de contrôle ne correspond pas.' : null,
                default => null,
            };
            if ($erreur !== null) {
                $this->error($erreur.' Rien n’a été enregistré.');

                return self::FAILURE;
            }
            $reglages->setAttribute($champ, $valeur === '' ? null : $valeur);
        }
        foreach ($images as $champ => [$fichier, $chemin]) {
            Storage::disk('local')->put($chemin, (string) file_get_contents($fichier));
            $this->giveToApplication($chemin);
            $reglages->setAttribute($champ, $chemin);
        }
        $reglages->save();

        $numeroRcs = (string) preg_replace('/\D/', '', (string) $reglages->rcs);
        if ($numeroRcs !== '' && $reglages->siren() !== '' && $numeroRcs !== $reglages->siren()) {
            $this->warn('Le numéro du RCS et le SIRET ne correspondent pas : les documents impriment les 9 premiers chiffres du SIRET.');
        }
        if ($reglages->missing() !== []) {
            $this->warn('Il manque encore : '.implode(', ', $reglages->missing()).'.');

            return self::FAILURE;
        }
        $this->info('Informations de l’hôtel enregistrées.');

        return self::SUCCESS;
    }

    /** Lancée en root dans le container, la commande créerait des images illisibles pour l'application. */
    private function giveToApplication(string $chemin): void
    {
        if (posix_geteuid() !== 0) {
            return;
        }
        $disque = Storage::disk('local');
        $racine = $disque->path('');
        foreach ([dirname($chemin), $chemin] as $element) {
            chown($disque->path($element), (int) fileowner($racine));
            chgrp($disque->path($element), (int) filegroup($racine));
        }
    }

    private function compact(string $texte): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $texte));
    }

    /** Clé de contrôle internationale (reste 1 modulo 97) : un chiffre faux enverrait les loyers ailleurs. */
    private function validIban(string $iban): bool
    {
        $iban = $this->compact($iban);
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        $reste = 0;
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $caractere) {
            foreach (str_split(ctype_digit($caractere) ? $caractere : (string) (ord($caractere) - 55)) as $chiffre) {
                $reste = ($reste * 10 + (int) $chiffre) % 97;
            }
        }

        return $reste === 1;
    }
}
