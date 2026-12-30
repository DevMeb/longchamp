<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\FrenchDates;
use App\Hotel\Services\HotelCalendar;
use App\Money\Money;
use Illuminate\Support\Facades\DB;

/** « Faire entrer » quelqu'un qui avait réservé. Même règle d'or que CheckIn : premier loyer ET caution payés. */
class EnterReservedStay
{
    public function __construct(
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly StoreIdentityPhoto $storeIdentityPhoto,
        private readonly LogActivity $logActivity,
    ) {}

    /** Première facture de loyer valable. */
    public static function firstInvoice(Stay $stay): ?Invoice
    {
        return $stay->invoices->first(fn (Invoice $invoice): bool => $invoice->kind === InvoiceKind::Rent && $invoice->cancelled_at === null);
    }

    /** @return list<string> Ce qui empêche encore d'entrer, dit au patron */
    public static function missing(Stay $stay): array
    {
        $facture = self::firstInvoice($stay);
        $manque = [];
        if ($facture === null) {
            $manque[] = 'La facture du premier loyer est annulée : refaites-la.';
        } elseif ($facture->remaining() > 0) {
            $manque[] = 'Le premier loyer n’est pas payé en entier : il reste '.Money::format($facture->remaining()).'.';
        }
        if ($stay->deposit?->received_on === null) {
            $manque[] = 'La caution n’est pas reçue.';
        }
        if ($stay->start_date->gt(HotelCalendar::today())) {
            $manque[] = 'L’arrivée est prévue le '.FrenchDates::full($stay->start_date).'.';
        }

        return $manque;
    }

    public function handle(Stay $stay, ?string $identityPhoto = null): void
    {
        DB::transaction(function () use ($stay, $identityPhoto): void {
            $stay = Stay::query()->lockForUpdate()->with(['person', 'deposit', 'invoices.lines', 'invoices.allocations.payment'])->findOrFail($stay->id);
            // Double appui : déjà dans la chambre
            if ($stay->status === StayStatus::Active) {
                return;
            }
            if ($stay->status !== StayStatus::Planned) {
                throw new HotelRuleException('Cette réservation est annulée.');
            }
            $manque = self::missing($stay);
            if ($manque !== []) {
                throw new HotelRuleException(implode(' ', $manque));
            }

            $stay->update(['status' => StayStatus::Active]);
            $this->createDueInvoices->handle($stay);
            $this->logActivity->handle('hotel.sejour.entree', $stay, after: ['start_date' => $stay->start_date->toDateString(), 'reservation' => true]);
            // En dernier : si la suite échouait, le fichier resterait sans trace
            if ($identityPhoto !== null) {
                $this->storeIdentityPhoto->handle($stay->person, $identityPhoto);
            }
        });
    }
}
