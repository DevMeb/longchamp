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

        $champs = [...Establishment::OBLIGATOIRES, 'phone' => 'Téléphone', 'email' => 'E-mail', 'iban' => 'IBAN'];
        foreach ($champs as $champ => $libelle) {
            $reglages->setAttribute($champ, $this->ask($libelle, $reglages->getAttribute($champ)));
        }
        foreach ($images as $champ => [$fichier, $chemin]) {
            Storage::disk('local')->put($chemin, (string) file_get_contents($fichier));
            $reglages->setAttribute($champ, $chemin);
        }
        $reglages->save();

        if ($reglages->missing() !== []) {
            $this->warn('Il manque encore : '.implode(', ', $reglages->missing()).'.');

            return self::FAILURE;
        }
        $this->info('Informations de l’hôtel enregistrées.');

        return self::SUCCESS;
    }
}
