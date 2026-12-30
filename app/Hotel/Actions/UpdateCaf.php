<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Écran « Sa situation CAF » : montant habituel, part de la CAF dans la dette d'avant l'application, situation.
 * Tout ou rien, puis les factures pas encore payées sont refaites si ce qu'elles demandent a changé.
 */
class UpdateCaf
{
    public function __construct(
        private readonly ChangeUsualCaf $changeUsualCaf,
        private readonly ChangeOpeningCaf $changeOpeningCaf,
        private readonly ChangeCafStatus $changeCafStatus,
        private readonly ReissueInvoices $reissueInvoices,
    ) {}

    /**
     * Montant vide : inchangé.
     *
     * @return array{change: bool, factures: list<string>} La situation a-t-elle changé ? Numéros des factures refaites
     */
    public function handle(Stay $stay, CafStatus $status, CarbonImmutable $from, ?int $usualCents = null, ?int $openingCents = null): array
    {
        return DB::transaction(function () use ($stay, $status, $from, $usualCents, $openingCents): array {
            if ($usualCents !== null) {
                $this->changeUsualCaf->handle($stay, $usualCents);
            }
            if ($openingCents !== null) {
                $this->changeOpeningCaf->handle($stay, $openingCents);
            }

            return [
                'change' => $this->changeCafStatus->handle($stay, $status, $from),
                'factures' => $this->reissueInvoices->updateAmounts($stay),
            ];
        });
    }
}
