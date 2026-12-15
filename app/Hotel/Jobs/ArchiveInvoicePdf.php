<?php

namespace App\Hotel\Jobs;

use App\Hotel\Models\Invoice;
use App\Hotel\Services\HotelDocuments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ArchiveInvoicePdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly Invoice $invoice,
        public readonly bool $nouvelleVersion = false,
    ) {}

    public function handle(HotelDocuments $documents): void
    {
        $documents->invoice($this->invoice, $this->nouvelleVersion);
    }
}
