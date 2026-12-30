<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StorePhoto;
use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ExtraCharges;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Facture divers : ce que le locataire a perdu ou abîmé, au prix écrit par le patron. Une facture comme les autres
 * (numéro, PDF, encaissement), sauf que la CAF ne la paie jamais.
 */
class IssueExtraInvoice
{
    public const int PHOTOS = 4;

    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly ExtraCharges $charges,
        private readonly HotelDocuments $documents,
        private readonly StorePhoto $storePhoto,
        private readonly LogActivity $logActivity,
    ) {}

    /**
     * @param  list<array{code: string, quantity: int, unit_cents: int, label: string|null}>  $lines
     * @param  list<string>  $photos  contenus des images
     * @param  bool  $exitPhotos  joint aussi les photos prises à la sortie pour les éléments facturés
     */
    public function handle(Stay $stay, array $lines, string $submissionKey, ?string $note = null, ?CarbonImmutable $dueOn = null, array $photos = [], bool $exitPhotos = false): Invoice
    {
        $today = HotelCalendar::today();
        $dueOn ??= $today;
        if ($dueOn->lt($today)) {
            throw new HotelRuleException('Cette date est passée.');
        }

        /** @var list<string> $fichiers */
        $fichiers = [];
        try {
            return DB::transaction(function () use ($stay, $lines, $submissionKey, $note, $today, $dueOn, $photos, $exitPhotos, &$fichiers): Invoice {
                $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
                $dejaLa = Invoice::firstWhere('submission_key', $submissionKey);
                if ($dejaLa !== null) {
                    return $dejaLa->stay_id === $stay->id ? $dejaLa : throw new HotelRuleException('Ce formulaire a déjà servi. Rouvrez-le et recommencez.');
                }
                if (! in_array($stay->status, [StayStatus::Active, StayStatus::Ended], true)) {
                    throw new HotelRuleException('Seul un locataire présent ou parti peut avoir cette facture.');
                }

                $invoice = $this->issueInvoice->handle($stay, InvoiceKind::Extra, $today, $today, $this->checked($stay, $lines), $dueOn);
                $invoice->update(['note' => blank($note) ? null : trim((string) $note), 'submission_key' => $submissionKey]);
                foreach ($photos as $photo) {
                    try {
                        $fichiers[] = $this->storePhoto->handle($invoice, Invoice::PHOTO, 'factures', $photo)->path;
                    } catch (UnreadableImage) {
                        throw new HotelRuleException('Une photo est illisible. Reprenez-la.');
                    }
                }
                if ($exitPhotos) {
                    $this->attachExitPhotos($stay, $invoice, array_column($lines, 'code'));
                }
                // Remarque et photos arrivent après l'émission ; le PDF, lui, n'est pas encore fabriqué
                $invoice->update(['print_data' => $this->documents->invoiceData($invoice, version: 1)]);
                // Ni remarque ni désignation libre dans le journal
                $this->logActivity->handle('hotel.facture.divers', $invoice, after: ['number' => $invoice->number, 'elements' => array_column($lines, 'code'), 'photos' => count($photos)]);

                return $invoice;
            });
        } catch (Throwable $erreur) {
            Storage::disk('local')->delete($fichiers);
            throw $erreur;
        }
    }

    /**
     * Même fichier, nouvelle ligne : il ne s'efface que si plus aucun document ne l'utilise (RemoveInspectionPhoto).
     *
     * @param  list<string>  $codes
     */
    private function attachExitPhotos(Stay $stay, Invoice $invoice, array $codes): void
    {
        foreach ($this->charges->exit($stay)->items ?? [] as $item) {
            if (in_array($item->element->value, $codes, true)) {
                $item->photos->each(fn (Document $photo) => $photo->replicate()->fill([
                    'documentable_type' => $invoice->getMorphClass(), 'documentable_id' => $invoice->id, 'type' => Invoice::PHOTO, 'number' => null,
                ])->save());
            }
        }
    }

    /**
     * @param  list<array{code: string, quantity: int, unit_cents: int, label: string|null}>  $lines
     * @return list<array{label: string, amount_cents: int, quantity: int, unit_price_cents: int, element: string}>
     */
    private function checked(Stay $stay, array $lines): array
    {
        if ($lines === []) {
            throw new HotelRuleException('Choisissez au moins une chose à facturer.');
        }
        $options = array_column($this->charges->options($stay), null, 'code');
        $lignes = [];
        foreach ($lines as $line) {
            $option = $options[$line['code']] ?? throw new HotelRuleException('Cet élément n’est pas dans sa chambre.');
            if ($line['quantity'] < 1 || $line['quantity'] > $option['maximum']) {
                throw new HotelRuleException("{$option['titre']} : pas plus de {$option['maximum']}, c’est ce qui a été remis.");
            }
            if ($line['unit_cents'] <= 0) {
                throw new HotelRuleException("{$option['titre']} : écrivez un montant.");
            }
            if ($line['code'] === InspectionElement::Other->value && blank($line['label'])) {
                throw new HotelRuleException('Dites ce que vous facturez dans « Autre ».');
            }
            $lignes[] = [
                'label' => ExtraCharges::label($line['code'], $line['label']),
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unit_cents'],
                'amount_cents' => $line['quantity'] * $line['unit_cents'],
                'element' => $line['code'],
            ];
        }

        return $lignes;
    }
}
