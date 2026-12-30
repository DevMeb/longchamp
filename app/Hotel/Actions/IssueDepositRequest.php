<?php

namespace App\Hotel\Actions;

use App\Hotel\Jobs\ArchiveDepositPdf;
use App\Hotel\Models\Deposit;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Numbering\Actions\TakeNextNumber;

/**
 * « Demande de dépôt de garantie » d'un nouvel arrivant : sa propre suite de numéros (DG-2027-0001), car une
 * caution n'est pas une recette. À appeler dans une transaction, séjour verrouillé.
 */
class IssueDepositRequest
{
    public function __construct(
        private readonly TakeNextNumber $takeNextNumber,
        private readonly HotelDocuments $documents,
    ) {}

    public function handle(Deposit $deposit): void
    {
        $deposit->update(['number' => $this->takeNextNumber->handle('depot_garantie', HotelCalendar::today()->year, 'DG-')]);
        $this->archive($deposit, 1);
    }

    /** Nom ou montant corrigé : même numéro, nouvelle version ; l'ancienne reste archivée. */
    public function revise(Deposit $deposit): void
    {
        if ($deposit->number !== null) {
            $this->archive($deposit, (int) ($deposit->print_data['version'] ?? 1) + 1);
        }
    }

    private function archive(Deposit $deposit, int $version): void
    {
        $deposit->update(['print_data' => $this->documents->depositData($deposit, $version)]);
        ArchiveDepositPdf::dispatch($deposit)->afterCommit();
    }
}
