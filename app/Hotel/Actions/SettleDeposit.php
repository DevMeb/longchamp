<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\Standing;
use Illuminate\Support\Facades\DB;

/**
 * Règle la caution d'un locataire : rendue, gardée pour ce qu'il doit (le reste est rendu), ou gardée en partie
 * pour des dégâts. La part gardée pour une dette devient un paiement ; celle gardée pour des dégâts, non.
 */
class SettleDeposit
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Stay $stay, DepositSettlement $choix, PaymentMethod $method, int $keptCents = 0, ?string $reason = null): void
    {
        DB::transaction(function () use ($stay, $choix, $method, $keptCents, $reason): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $caution = Deposit::whereNull('cancelled_at')->where('stay_id', $stay->id)->first() ?? throw new HotelRuleException('Aucune caution à régler.');
            if ($caution->received_on === null) {
                throw new HotelRuleException('Cette caution n’est pas encore reçue.');
            }
            if ($caution->settlement !== null) {
                throw new HotelRuleException('Cette caution est déjà réglée.');
            }

            $gardee = match ($choix) {
                DepositSettlement::Returned => 0,
                DepositSettlement::KeptForDebt => min($caution->amount_cents, $this->owed($stay)),
                DepositSettlement::PartiallyKept => $keptCents,
            };
            if ($choix === DepositSettlement::KeptForDebt && $gardee <= 0) {
                throw new HotelRuleException('Il ne doit rien : la caution est à rendre.');
            }
            if ($choix === DepositSettlement::PartiallyKept && ($gardee <= 0 || $gardee > $caution->amount_cents)) {
                throw new HotelRuleException('La part gardée ne peut pas dépasser la caution.');
            }
            if ($choix === DepositSettlement::PartiallyKept && trim((string) $reason) === '') {
                throw new HotelRuleException('Dites pourquoi vous gardez une partie de la caution.');
            }

            $today = HotelCalendar::today();
            if ($choix === DepositSettlement::KeptForDebt) {
                $payment = Payment::create(['stay_id' => $stay->id, 'payer_kind' => PayerKind::Deposit, 'amount_cents' => $gardee, 'received_on' => $today]);
                $this->allocatePayments->handle($stay, $payment);
            }
            $rendue = $caution->amount_cents - $gardee;
            if ($rendue > 0) {
                Refund::create(['stay_id' => $stay->id, 'amount_cents' => $rendue, 'method' => $method, 'refunded_on' => $today, 'reason' => Refund::CAUTION]);
            }

            $caution->update([
                'settlement' => $choix,
                'returned_cents' => $rendue,
                'kept_cents' => $gardee,
                'kept_reason' => $choix === DepositSettlement::PartiallyKept ? trim((string) $reason) : null,
                'settled_on' => $today,
            ]);
            // Le motif, texte libre, reste sur la caution
            $this->logActivity->handle('hotel.caution.reglee', $stay, after: ['settlement' => $choix->value, 'returned_cents' => $rendue, 'kept_cents' => $gardee]);
        });
    }

    /** Ce que doit le locataire, plus ce que la CAF n'a pas versé à temps : l'écran l'annonce avant ce choix. */
    private function owed(Stay $stay): int
    {
        $etat = Standing::of($stay->load(Standing::RELATIONS));

        return $etat->fromTenant() + $etat->cafLate;
    }
}
