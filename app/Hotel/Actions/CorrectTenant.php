<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Jobs\ArchiveReceiptPdf;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Stay;
use App\Hotel\Services\BillingPeriod;
use App\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Corrige une faute de saisie : nom, téléphone, caution, jour de paiement. Les PDF déjà émis à ce séjour ont une
 * nouvelle version quand le nom ou la caution qu'ils portent change ; l'ancienne reste archivée.
 */
class CorrectTenant
{
    public function __construct(
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly LogActivity $logActivity,
        private readonly IssueDepositRequest $issueDepositRequest,
    ) {}

    /** Seulement pour un locataire repris dont l'application n'a encore fait aucune facture de loyer. */
    public static function canChangeBillingDay(Stay $stay): bool
    {
        return $stay->status === StayStatus::Active && $stay->isResumed() && ! $stay->invoices()->where('kind', 'rent')->exists();
    }

    /** $depositCents vide = caution inchangée (déjà réglée) ; $billingDay vide = jour inchangé. */
    public function handle(Stay $stay, string $firstName, string $lastName, ?string $phone, ?int $depositCents, ?int $billingDay): void
    {
        DB::transaction(function () use ($stay, $firstName, $lastName, $phone, $depositCents, $billingDay): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if (! in_array($stay->status, [StayStatus::Active, StayStatus::Planned], true)) {
                throw new HotelRuleException('Ce locataire est parti : sa fiche ne se modifie plus.');
            }

            $stay->person->fill(['first_name' => trim($firstName), 'last_name' => trim($lastName), 'phone' => $phone]);
            $nomChange = $stay->person->isDirty(['first_name', 'last_name']);
            // Ni nom ni téléphone dans le journal : seulement ce qui a changé
            $champs = array_keys($stay->person->getDirty());
            $stay->person->save();

            $cautionChange = $depositCents !== null && $this->correctDeposit($stay, $depositCents);
            if ($billingDay !== null && $billingDay !== $stay->billing_day) {
                if (! self::canChangeBillingDay($stay)) {
                    throw new HotelRuleException('Une facture de loyer est déjà faite : le jour de paiement ne se change plus.');
                }
                // Depuis le jour de la reprise, pas celui de la correction : une échéance passée entre-temps serait perdue
                $reprise = CarbonImmutable::parse($stay->created_at->setTimezone(config('site.timezone'))->toDateString(), 'UTC');
                $stay->update(['billing_day' => $billingDay, 'billing_starts_on' => BillingPeriod::nextDueDate($reprise, $billingDay)]);
                $this->createDueInvoices->handle($stay);
                $champs[] = 'billing_day';
            }

            if ($nomChange || $cautionChange) {
                $this->reissue($stay->refresh(), $nomChange, $cautionChange);
            }
            if ($champs !== []) {
                $this->logActivity->handle('hotel.locataire.corrige', $stay, after: ['champs' => $champs]);
            }
        });
    }

    private function correctDeposit(Stay $stay, int $cents): bool
    {
        $caution = $stay->deposit;
        $avant = (int) $caution?->amount_cents;
        if ($cents === $avant) {
            return false;
        }
        if ($caution !== null && $caution->settlement !== null) {
            throw new HotelRuleException('Cette caution est déjà réglée.');
        }
        if ($cents === 0 && ! $stay->isResumed()) {
            throw new HotelRuleException('Personne n’entre sans caution : écrivez son montant.');
        }

        match (true) {
            $caution === null => Deposit::create(['stay_id' => $stay->id, 'amount_cents' => $cents, 'method' => PaymentMethod::Cash, 'received_on' => $stay->start_date]),
            $cents === 0 => $caution->update(['cancelled_at' => now()]),
            default => $caution->update(['amount_cents' => $cents]),
        };
        $this->logActivity->handle('hotel.caution.corrigee', $stay, ['amount_cents' => $avant], ['amount_cents' => $cents]);

        return true;
    }

    /** Même contenu qu'à l'émission, sauf le nom et la caution. */
    private function reissue(Stay $stay, bool $nomChange, bool $cautionChange): void
    {
        $nom = $stay->person->fullName();
        if ($stay->deposit !== null) {
            $this->issueDepositRequest->revise($stay->deposit);
        }
        if ($nomChange) {
            foreach ($stay->invoices()->valid()->with('stay.person')->get() as $invoice) {
                $invoice->update(['print_data' => $this->nextVersion($invoice->print_data, ['locataire' => $nom, 'reference' => $invoice->transferReference()])]);
                ArchiveInvoicePdf::dispatch($invoice)->afterCommit();
            }
        }
        foreach ($stay->payments()->valid()->whereNotNull('receipt_number')->get() as $payment) {
            // Seul le reçu d'arrivée payé en espèces parle de la caution
            $parleCaution = isset($payment->print_data['caution']);
            if ($nomChange || ($cautionChange && $parleCaution)) {
                $corrections = ['locataire' => $nom, ...$cautionChange && $parleCaution ? ['caution' => $stay->deposit === null ? null : Money::formatFull($stay->deposit->amount_cents)] : []];
                $payment->update(['print_data' => $this->nextVersion($payment->print_data, $corrections)]);
                ArchiveReceiptPdf::dispatch($payment)->afterCommit();
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $donnees
     * @param  array<string, mixed>  $corrections
     * @return array<string, mixed>
     */
    private function nextVersion(?array $donnees, array $corrections): array
    {
        return [...$donnees ?? [], ...$corrections, 'version' => (int) ($donnees['version'] ?? 1) + 1];
    }
}
