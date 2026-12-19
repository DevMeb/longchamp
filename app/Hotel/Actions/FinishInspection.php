<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StoreSignature;
use App\Documents\UnreadableImage;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * « Terminer » : signé à l'écran, refusé (avec un motif), ou à signer sur papier. Le contenu est figé ; sur
 * papier, l'état des lieux n'est terminé qu'avec la photo de la feuille signée (AddSignedPage).
 */
class FinishInspection
{
    public function __construct(
        private readonly StoreSignature $storeSignature,
        private readonly LogActivity $logActivity,
    ) {}

    /** $fingerprint : empreinte de ce qui a été relu avant de signer. */
    public function handle(Inspection $inspection, InspectionMode $mode, string $fingerprint, ?string $signaturePng = null, ?string $reason = null): void
    {
        $signature = null;
        try {
            DB::transaction(function () use ($inspection, $mode, $fingerprint, $signaturePng, $reason, &$signature): void {
                $actuel = $inspection->lock();
                // Double appui : déjà terminé, rien de plus à faire
                if ($actuel->isClosed() && $actuel->cancelled_at === null) {
                    return;
                }
                $actuel = $actuel->lockForEdit();
                if ($actuel->keys_count === null) {
                    throw new HotelRuleException('Écrivez le nombre de clés remises.');
                }
                if (! hash_equals($actuel->fingerprint(), $fingerprint)) {
                    throw new HotelRuleException('L’état des lieux a changé. Relisez-le, puis faites signer à nouveau.');
                }
                if ($mode === InspectionMode::Refused && blank($reason)) {
                    throw new HotelRuleException('Dites pourquoi le locataire ne signe pas.');
                }
                $signature = $mode === InspectionMode::Screen ? $this->sign((string) $signaturePng) : null;

                $actuel->update([
                    'mode' => $mode,
                    'refusal_reason' => $mode === InspectionMode::Refused ? trim((string) $reason) : null,
                    'signature_path' => $signature['path'] ?? null,
                    'signature_sha256' => $signature['sha256'] ?? null,
                    'closed_at' => now(),
                    'completed_at' => $mode === InspectionMode::Paper ? null : now(),
                ]);
                // Le motif, texte libre, reste sur l'état des lieux
                $this->logActivity->handle('hotel.etat_lieux.termine', $actuel, after: ['mode' => $mode->value]);
            });
        } catch (Throwable $erreur) {
            if ($signature !== null) {
                Storage::disk('local')->delete($signature['path']);
            }
            throw $erreur;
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
