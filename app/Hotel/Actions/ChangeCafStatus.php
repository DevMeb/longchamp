<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Nouvelle situation CAF à partir d'une date. Aucun effet sur les factures, qui portent toujours le loyer complet. */
class ChangeCafStatus
{
    public function __construct(
        private readonly LogActivity $logActivity,
        private readonly ChangeUsualCaf $changeUsualCaf,
    ) {}

    /** $usualCents : versement habituel écrit sur le même écran. @return bool La situation a-t-elle changé ? */
    public function handle(Stay $stay, CafStatus $status, CarbonImmutable $from, ?int $usualCents = null): bool
    {
        if ($from->lt($stay->start_date)) {
            throw new HotelRuleException('Cette date est avant son arrivée.');
        }

        return DB::transaction(function () use ($stay, $status, $from, $usualCents): bool {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Active) {
                throw new HotelRuleException('Ce locataire est parti.');
            }
            if ($usualCents !== null) {
                $this->changeUsualCaf->handle($stay, $usualCents);
            }
            $avant = $stay->cafStatusOn($from);
            // Même situation et rien de prévu ensuite : rien à écrire
            if ($avant === $status && ! $stay->cafStatuses()->whereDate('effective_from', '>=', $from)->exists()) {
                return false;
            }

            $stay->cafStatuses()->whereDate('effective_from', '>=', $from)->delete();
            $stay->cafStatuses()->create(['status' => $status, 'effective_from' => $from]);
            $this->logActivity->handle('hotel.sejour.caf', $stay, ['status' => $avant->value], ['status' => $status->value, 'effective_from' => $from->toDateString()]);

            return true;
        });
    }
}
