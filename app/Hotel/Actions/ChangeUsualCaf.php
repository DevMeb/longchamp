<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRent;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\Standing;
use App\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * « La CAF verse d'habitude », écrit par le patron. Vaut tout de suite, jusqu'au prochain versement reçu, qui
 * redonne la main au montant réel. Ce n'est pas un paiement : rien n'est encaissé, le total des factures
 * ne change pas ; leur PDF suit (UpdateCaf).
 */
class ChangeUsualCaf
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /** @return bool Faux si c'était déjà ce montant */
    public function handle(Stay $stay, int $cents): bool
    {
        return DB::transaction(function () use ($stay, $cents): bool {
            $stay = Stay::query()->lockForUpdate()->with(Standing::RELATIONS)->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Active) {
                throw new HotelRuleException('Ce locataire est parti.');
            }
            $avant = $stay->usualCafAmount();
            if ($cents === $avant) {
                return false;
            }
            // Loyer d'aujourd'hui ou déjà prévu : au-delà, c'est un rappel, ou une faute de frappe
            $loyer = (int) $stay->rents->filter(fn (StayRent $rent): bool => $rent->is($stay->rentOn(HotelCalendar::today())) || $rent->effective_from->gt(HotelCalendar::today()))->max('amount_cents');
            if ($cents <= 0 || $cents > $loyer) {
                throw new HotelRuleException('Ce montant dépasse son loyer ('.Money::format($loyer).'). Un rappel se note dans « La CAF a payé ».');
            }

            $stay->update(['usual_caf_cents' => $cents, 'usual_caf_set_at' => now()]);
            $this->logActivity->handle('hotel.sejour.caf_habituel', $stay, ['amount_cents' => $avant], ['amount_cents' => $cents]);

            return true;
        });
    }
}
