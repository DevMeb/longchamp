<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Models\Document;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Person;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photo de la pièce d'identité, sur le disque privé. L'image est redessinée : ses données cachées (lieu de la
 * prise de vue, téléphone) disparaissent, ainsi que tout contenu glissé dans le fichier d'origine.
 */
class StoreIdentityPhoto
{
    private const int COTE_MAXIMUM = 2000;

    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Person $person, string $contenu): Document
    {
        $image = @imagecreatefromstring($contenu);
        if ($image === false) {
            throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
        }
        $image = $this->upright($image, $contenu);
        $echelle = min(1, self::COTE_MAXIMUM / max(imagesx($image), imagesy($image)));
        $reduite = imagescale($image, max(1, (int) round(imagesx($image) * $echelle)), max(1, (int) round(imagesy($image) * $echelle)));
        if ($reduite === false) {
            throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
        }

        ob_start();
        imagejpeg($reduite, null, 82);
        $jpeg = (string) ob_get_clean();

        $chemin = 'identites/'.Str::lower(Str::random(40)).'.jpg';
        Storage::disk('local')->put($chemin, $jpeg);

        $document = Document::create([
            'documentable_type' => $person->getMorphClass(),
            'documentable_id' => $person->id,
            'type' => 'identite',
            'path' => $chemin,
            'sha256' => hash('sha256', $jpeg),
            'generated_at' => now(),
        ]);
        $this->logActivity->handle('hotel.identite.ajoutee', $person);

        return $document;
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
