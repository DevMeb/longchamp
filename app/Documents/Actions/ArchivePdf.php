<?php

namespace App\Documents\Actions;

use App\Documents\Models\Document;
use App\Settings\Models\Establishment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Produit un PDF et l'archive. Une version existante n'est jamais remplacée (index unique). Refuse tant que
 * l'en-tête obligatoire manque, ou que la signature ou le cachet enregistrés sont illisibles : un document émis
 * sans eux le resterait pour toujours.
 */
class ArchivePdf
{
    /** @param  array<string, mixed>  $donnees  variables de la vue */
    public function handle(Model $sujet, string $type, string $numero, int $version, string $vue, array $donnees): Document
    {
        $contenu = $this->render($vue, $donnees);

        // Partie aléatoire : le nom d'un fichier ne se devine pas depuis le numéro
        $chemin = "documents/{$type}/{$numero}-v{$version}-".Str::lower(Str::random(12)).'.pdf';
        if (! Storage::disk('local')->put($chemin, $contenu)) {
            throw new RuntimeException("Archivage impossible : {$chemin}");
        }

        return Document::create([
            'documentable_type' => $sujet->getMorphClass(),
            'documentable_id' => $sujet->getKey(),
            'type' => $type,
            'number' => $numero,
            'version' => $version,
            'path' => $chemin,
            'sha256' => hash('sha256', $contenu),
            'generated_at' => now(),
        ]);
    }

    /**
     * PDF sans l'archiver. $signe : avec la signature et le cachet de l'hôtel ; jamais sur un projet ni une affiche.
     *
     * @param  array<string, mixed>  $donnees  variables de la vue
     */
    public function render(string $vue, array $donnees, bool $signe = true): string
    {
        $etablissement = Establishment::current();
        if ($etablissement->missing() !== []) {
            throw new RuntimeException('PDF impossible, informations de l’hôtel incomplètes (etablissement:definir) : '.implode(', ', $etablissement->missing()).'.');
        }

        return Pdf::loadView($vue, [
            ...$donnees,
            'etablissement' => $etablissement,
            'signature' => $signe ? $this->image('signature', $etablissement->signature_path) : null,
            'cachet' => $signe ? $this->image('cachet', $etablissement->stamp_path) : null,
        ])->output();
    }

    /** Image intégrée au PDF (aucun accès au disque ni au réseau par DomPDF). */
    private function image(string $nom, ?string $chemin): ?string
    {
        if ($chemin === null) {
            return null;
        }
        $contenu = Storage::disk('local')->get($chemin) ?? throw new RuntimeException("PDF impossible, image illisible : {$nom} (droits du fichier, ou etablissement:definir).");

        return 'data:'.(str_ends_with($chemin, '.png') ? 'image/png' : 'image/jpeg').';base64,'.base64_encode($contenu);
    }
}
