<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StoreSignature;
use App\Documents\UnreadableImage;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveContractPdf;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractDirectory;
use App\Hotel\Services\ContractText;
use App\Hotel\Services\HotelCalendar;
use App\Numbering\Actions\TakeNextNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Une seule signature pour le contrat, le règlement intérieur et l'état des lieux, qui se termine en même temps. Sur
 * papier, le contrat n'est terminé qu'avec la photo de la feuille signée (AddContractPage).
 */
class SignContract
{
    public function __construct(
        private readonly ContractDirectory $contracts,
        private readonly FinishInspection $finishInspection,
        private readonly StoreSignature $storeSignature,
        private readonly TakeNextNumber $takeNextNumber,
        private readonly LogActivity $logActivity,
    ) {}

    /**
     * $fingerprint : empreinte de ce qui a été lu avant de signer. $guardian : nom du tuteur si c'est lui qui signe.
     */
    public function handle(Stay $stay, InspectionMode $mode, string $fingerprint, ?string $signaturePng = null, ?string $guardian = null): Contract
    {
        if (! ContractText::isValidated()) {
            throw new HotelRuleException('Le texte du contrat n’est pas encore validé : il ne se signe pas.');
        }
        if ($mode === InspectionMode::Refused) {
            throw new HotelRuleException('Un contrat se signe, ou n’existe pas.');
        }

        /** @var list<string> $fichiers */
        $fichiers = [];
        try {
            return DB::transaction(function () use ($stay, $mode, $fingerprint, $signaturePng, $guardian, &$fichiers): Contract {
                $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
                // Double appui : déjà signé
                $existant = $stay->contracts()->valid()->first();
                if ($existant !== null) {
                    return $existant;
                }
                if ($stay->status !== StayStatus::Active) {
                    throw new HotelRuleException('Ce locataire n’est pas dans la chambre.');
                }
                $inspection = $this->contracts->inspection($stay);
                if ($inspection === null && $this->contracts->needsInspection($stay)) {
                    throw new HotelRuleException('Faites d’abord l’état des lieux : il se signe avec le contrat.');
                }
                if (! hash_equals($this->contracts->fingerprint($stay), $fingerprint)) {
                    throw new HotelRuleException('Le contrat ou l’état des lieux a changé. Relisez, puis faites signer à nouveau.');
                }

                $signature = null;
                if ($mode === InspectionMode::Screen) {
                    $signature = $this->sign((string) $signaturePng);
                    $fichiers[] = $signature['path'];
                }
                $contenu = $this->contracts->content($stay);
                if ($inspection !== null && ! $inspection->isClosed()) {
                    $this->finish($inspection, $mode, $signaturePng, $fichiers);
                }

                $contract = Contract::create([
                    'number' => $numero = $this->takeNextNumber->handle('contrat', HotelCalendar::today()->year, 'C-'),
                    'stay_id' => $stay->id,
                    'inspection_id' => $inspection?->id,
                    'mode' => $mode,
                    'signature_path' => $signature['path'] ?? null,
                    'signature_sha256' => $signature['sha256'] ?? null,
                    'print_data' => [
                        ...$contenu,
                        'numero' => $numero,
                        'date' => HotelCalendar::today()->locale('fr')->isoFormat('Do MMMM YYYY'),
                        'signataire' => $guardian,
                    ],
                    'completed_at' => $mode === InspectionMode::Paper ? null : now(),
                ]);
                $this->logActivity->handle('hotel.contrat.signe', $contract, after: ['number' => $numero, 'mode' => $mode->value, 'tuteur' => $guardian !== null]);
                ArchiveContractPdf::dispatch($contract)->afterCommit();

                return $contract;
            });
        } catch (Throwable $erreur) {
            // Rien n'est signé : aucune signature ne reste sur le disque
            Storage::disk('local')->delete($fichiers);
            throw $erreur;
        }
    }

    /** @param  list<string>  $fichiers */
    private function finish(Inspection $inspection, InspectionMode $mode, ?string $signaturePng, array &$fichiers): void
    {
        $this->finishInspection->handle($inspection, $mode, $inspection->fingerprint(), $signaturePng);
        $inspection->refresh();
        if ($inspection->signature_path !== null) {
            $fichiers[] = $inspection->signature_path;
        }
        // La feuille signée est celle du contrat : pas de photo à part
        if ($mode === InspectionMode::Paper) {
            $inspection->update(['completed_at' => now()]);
        }
    }

    /** @return array{path: string, sha256: string} */
    private function sign(string $png): array
    {
        try {
            return $this->storeSignature->handle($png);
        } catch (UnreadableImage) {
            throw new HotelRuleException('La signature est vide. Faites signer dans le cadre.');
        }
    }
}
