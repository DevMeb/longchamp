<?php

namespace App\Documents\Actions;

use App\Documents\Models\Document;
use App\Settings\Models\Establishment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Produit un PDF et l'archive. Chaque appel crée une version ; les précédentes restent en place. */
class ArchivePdf
{
    /** @param  array<string, mixed>  $donnees  variables de la vue `pdf.{type}` */
    public function handle(Model $sujet, string $type, string $numero, string $vue, array $donnees): Document
    {
        $etablissement = Establishment::current();
        $contenu = Pdf::loadView($vue, [
            ...$donnees,
            'etablissement' => $etablissement,
            'signature' => $this->image($etablissement->signature_path),
            'cachet' => $this->image($etablissement->stamp_path),
        ])->output();

        return DB::transaction(function () use ($sujet, $type, $numero, $contenu): Document {
            $version = 1 + (int) Document::where(['type' => $type, 'number' => $numero])->lockForUpdate()->max('version');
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
        });
    }

    /** Image intégrée au PDF (aucun accès au disque ni au réseau par DomPDF). */
    private function image(?string $chemin): ?string
    {
        $contenu = $chemin === null ? null : Storage::disk('local')->get($chemin);
        if ($contenu === null) {
            return null;
        }

        return 'data:'.(str_ends_with((string) $chemin, '.png') ? 'image/png' : 'image/jpeg').';base64,'.base64_encode($contenu);
    }
}
