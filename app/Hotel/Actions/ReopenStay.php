<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;

/**
 * « Je me suis trompé : il n'est pas sorti ». Remet le séjour comme avant : chambre, caution, argent rendu.
 * Les factures annulées par la sortie sont refaites, avec un nouveau numéro. Possible tant que la chambre est
 * restée libre.
 */
class ReopenStay
{
    public function __construct(
        private readonly CancelDepositSettlement $cancelDepositSettlement,
        private readonly RedoInvoice $redoInvoice,
        private readonly LogActivity $logActivity,
    ) {}

    /** Au-delà, les loyers manquants seraient tous refacturés d'un coup. */
    public const int JOURS = 30;

    public static function isPossible(Stay $stay): bool
    {
        return $stay->status === StayStatus::Ended && $stay->end_date !== null && $stay->end_date->gte(HotelCalendar::today()->subDays(self::JOURS));
    }

    public function handle(Stay $stay): void
    {
        DB::transaction(function () use ($stay): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Ended || $stay->end_date === null) {
                throw new HotelRuleException('Ce locataire n’est pas parti.');
            }
            if (! self::isPossible($stay)) {
                throw new HotelRuleException('Cette sortie date de plus de '.self::JOURS.' jours : elle ne peut plus être annulée. S’il revient, faites-le entrer.');
            }
            $occupation = $stay->occupations()->orderByDesc('from_date')->orderByDesc('id')->firstOrFail();
            $room = Room::query()->lockForUpdate()->findOrFail($occupation->room_id);
            if ($room->occupations()->real()->whereKeyNot($occupation->id)->where(fn ($autre) => $autre->whereNull('to_date')->orWhereDate('to_date', '>', $stay->end_date))->exists()) {
                throw new HotelRuleException("La chambre {$room->number} a été relouée : la sortie ne peut plus être annulée.");
            }
            if ($stay->person->stays()->where('status', StayStatus::Active)->exists()) {
                throw new HotelRuleException('Cette personne est déjà revenue dans une autre chambre.');
            }

            if ($stay->deposit?->settlement !== null) {
                $this->cancelDepositSettlement->handle($stay);
            }
            Refund::where('stay_id', $stay->id)->whereNull('cancelled_at')->where('reason', Refund::MOIS_PAYE_D_AVANCE)->update(['cancelled_at' => now()]);

            // Il n'est pas parti : l'état des lieux de sortie se refera le vrai jour
            $occupation->inspections()->valid()->where('direction', InspectionDirection::Exit)->update(['cancelled_at' => now()]);

            $fin = $stay->end_date;
            $occupation->update(['to_date' => null]);
            $stay->update(['status' => StayStatus::Active, 'end_date' => null, 'planned_end_date' => null]);

            $annulees = $stay->invoices()->whereNotNull('cancelled_at')->where('cancel_reason', CheckOut::MOTIF)->whereDate('period_start', '>=', $fin)
                // Sorti deux fois : seule la dernière annulée porte l'argent et le bon montant
                ->reorder('id', 'desc')->get()->unique(fn (Invoice $invoice): string => $invoice->kind->value.$invoice->period_start->toDateString())->sortBy('period_start');
            foreach ($annulees as $invoice) {
                $refaite = Invoice::valid()->where('stay_id', $stay->id)->where('kind', $invoice->kind)->whereDate('period_start', $invoice->period_start)->exists();
                if (! $refaite) {
                    $this->redoInvoice->handle($invoice);
                }
            }
            $this->logActivity->handle('hotel.sejour.sortie_annulee', $stay, ['end_date' => $fin->toDateString()]);
        });
    }
}
