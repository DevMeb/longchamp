<?php

namespace App\Documents\Actions;

use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Range une photo sur le disque privé. L'image est redessinée : ses données cachées (lieu de la prise de vue,
 * téléphone) disparaissent, ainsi que tout contenu glissé dans le fichier d'origine.
 */
class StorePhoto
{
    private const int COTE_MAXIMUM = 2000;

    /**
     * $cle : identifiant d'envoi facultatif, unique pour ce type (index de la table documents).
     *
     * @throws UnreadableImage
     */
    public function handle(Model $sujet, string $type, string $dossier, string $contenu, ?string $cle = null): Document
    {
        $image = @imagecreatefromstring($contenu);
        if ($image === false) {
            throw new UnreadableImage('Photo illisible.');
        }
        $echelle = min(1, self::COTE_MAXIMUM / max(imagesx($image), imagesy($image)));
        $reduite = imagescale($image, max(1, (int) round(imagesx($image) * $echelle)), max(1, (int) round(imagesy($image) * $echelle)));
        if ($reduite === false) {
            throw new UnreadableImage('Photo illisible.');
        }
        // Réduire avant de tourner : la grande image n'est jamais deux fois en mémoire
        unset($image);
        $reduite = $this->upright($reduite, $contenu);

        ob_start();
        imagejpeg($reduite, null, 82);
        $jpeg = (string) ob_get_clean();

        $chemin = "{$dossier}/".Str::lower(Str::random(40)).'.jpg';
        if (! Storage::disk('local')->put($chemin, $jpeg)) {
            throw new RuntimeException('Photo non enregistrée : disque plein ou inaccessible.');
        }

        try {
            return Document::create([
                'documentable_type' => $sujet->getMorphClass(),
                'documentable_id' => $sujet->getKey(),
                'type' => $type,
                'number' => $cle,
                'path' => $chemin,
                'sha256' => hash('sha256', $jpeg),
                'generated_at' => now(),
            ]);
        } catch (Throwable $erreur) {
            // Pas de photo sans ligne en base : la purge RGPD ne la trouverait jamais
            Storage::disk('local')->delete($chemin);
            throw $erreur;
        }
    }

    /** Le sens de la photo est dans les données cachées, perdues en redessinant : on tourne l'image avant. */
    private function upright(\GdImage $image, string $contenu): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data('data://image/jpeg;base64,'.base64_encode($contenu)) : false;
        $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
