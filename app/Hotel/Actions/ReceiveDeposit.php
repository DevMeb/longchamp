<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;

/** « Caution reçue » d'une réservation, toujours en espèces : la demande de dépôt de garantie devient soldée, sous le même numéro. */
class ReceiveDeposit
{
    public function __construct(
        private readonly IssueDepositRequest $issueDepositRequest,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Stay $stay): void
    {
        $this->change($stay, true);
    }

    /** « Je me suis trompé » : de nouveau à payer. */
    public function undo(Stay $stay): void
    {
        $this->change($stay, false);
    }

    private function change(Stay $stay, bool $recue): void
    {
        DB::transaction(function () use ($stay, $recue): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Planned) {
                throw new HotelRuleException('Cette réservation est terminée.');
            }
            $caution = Deposit::whereNull('cancelled_at')->where('stay_id', $stay->id)->firstOrFail();
            // Double appui : déjà fait
            if (($caution->received_on !== null) === $recue) {
                return;
            }

            $caution->update(['method' => $recue ? PaymentMethod::Cash : null, 'received_on' => $recue ? HotelCalendar::today() : null]);
            $this->issueDepositRequest->revise($caution);
            $this->logActivity->handle($recue ? 'hotel.caution.recue' : 'hotel.caution.reception_annulee', $stay, after: ['amount_cents' => $caution->amount_cents]);
        });
    }
}
