<?php

namespace App\Documents\Actions;

use App\Documents\UnreadableImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Range une signature tracée au doigt (PNG), redessinée sur fond blanc. Une signature vide est refusée. */
class StoreSignature
{
    private const int LARGEUR_MAXIMUM = 1600;

    private const int HAUTEUR_MAXIMUM = 800;

    /** En dessous, c'est un doigt posé par erreur, pas une signature. */
    private const int POINTS_MINIMUM = 200;

    /**
     * @return array{path: string, sha256: string}
     *
     * @throws UnreadableImage
     */
    public function handle(string $png): array
    {
        // La taille se lit avant d'ouvrir l'image : une image énorme remplirait la mémoire
        $taille = @getimagesizefromstring($png);
        if ($taille === false || $taille[2] !== IMAGETYPE_PNG || $taille[0] > self::LARGEUR_MAXIMUM || $taille[1] > self::HAUTEUR_MAXIMUM) {
            throw new UnreadableImage('Signature illisible ou trop grande.');
        }
        $trace = @imagecreatefromstring($png);
        if ($trace === false) {
            throw new UnreadableImage('Signature illisible.');
        }

        $image = imagecreatetruecolor($taille[0], $taille[1]);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopy($image, $trace, 0, 0, 0, 0, $taille[0], $taille[1]);
        if (! $this->isDrawn($image)) {
            throw new UnreadableImage('Signature vide.');
        }

        ob_start();
        imagepng($image);
        $contenu = (string) ob_get_clean();
        $chemin = 'signatures/'.Str::lower(Str::random(40)).'.png';
        if (! Storage::disk('local')->put($chemin, $contenu)) {
            throw new RuntimeException('Signature non enregistrée : disque plein ou inaccessible.');
        }

        return ['path' => $chemin, 'sha256' => hash('sha256', $contenu)];
    }

    private function isDrawn(\GdImage $image): bool
    {
        $fonces = 0;
        for ($y = 0, $hauteur = imagesy($image); $y < $hauteur; $y++) {
            for ($x = 0, $largeur = imagesx($image); $x < $largeur; $x++) {
                $couleur = (int) imagecolorat($image, $x, $y);
                if ((($couleur >> 16) & 0xFF) + (($couleur >> 8) & 0xFF) + ($couleur & 0xFF) < 384 && ++$fonces >= self::POINTS_MINIMUM) {
                    return true;
                }
            }
        }

        return false;
    }
}
