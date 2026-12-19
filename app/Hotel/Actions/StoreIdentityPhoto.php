<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StorePhoto;
use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Person;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Photo de la pièce d'identité, sur le disque privé et sans données cachées (StorePhoto). */
class StoreIdentityPhoto
{
    public function __construct(
        private readonly StorePhoto $storePhoto,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Person $person, string $contenu): Document
    {
        try {
            $document = $this->storePhoto->handle($person, 'identite', 'identites', $contenu);
        } catch (UnreadableImage) {
            throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
        }

        try {
            $this->logActivity->handle('hotel.identite.ajoutee', $person);
        } catch (Throwable $erreur) {
            // La transaction efface la ligne ; le fichier, lui, resterait sans trace
            Storage::disk('local')->delete($document->path);
            throw $erreur;
        }

        return $document;
    }
}
