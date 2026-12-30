<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\ArchivePdf;
use App\Documents\Models\Document;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\ResidenceCertificate;
use App\Settings\Models\Establishment;
use Illuminate\Support\Facades\DB;

/** Fait et archive une attestation de résidence à la date du jour. Chacune est une nouvelle version : les anciennes restent. */
class IssueResidenceCertificate
{
    public function __construct(
        private readonly ResidenceCertificate $certificate,
        private readonly ArchivePdf $archivePdf,
        private readonly LogActivity $logActivity,
    ) {}

    /** $withRent : écrit aussi son loyer, seulement si le patron le demande */
    public function handle(Stay $stay, bool $withRent): Document
    {
        $etablissement = Establishment::current();
        if (! $etablissement->hasSignatory()) {
            throw new HotelRuleException('Il manque le nom de la personne qui signe les attestations. Il se règle sur le serveur.');
        }

        return DB::transaction(function () use ($stay, $withRent, $etablissement): Document {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $contenu = $this->certificate->content($stay);
            $version = (int) $stay->certificates()->max('version') + 1;

            $document = $this->archivePdf->handle($stay, 'attestation', "ATT-{$stay->id}", $version, 'pdf.attestation', [
                ...$contenu,
                'loyer' => $withRent ? $contenu['loyer'] : null,
                'date' => HotelCalendar::today()->locale('fr')->isoFormat('Do MMMM YYYY'),
                'signataire' => $etablissement->signatory_name,
                'qualite' => $etablissement->signatory_title,
            ]);
            $this->logActivity->handle('hotel.attestation.faite', $stay, after: ['version' => $version, 'loyer' => $withRent]);

            return $document;
        });
    }
}
