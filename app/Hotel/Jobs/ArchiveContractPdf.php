<?php

namespace App\Hotel\Jobs;

use App\Hotel\Models\Contract;
use App\Hotel\Services\HotelDocuments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ArchiveContractPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly Contract $contract) {}

    public function handle(HotelDocuments $documents): void
    {
        $documents->contract($this->contract);
    }
}
