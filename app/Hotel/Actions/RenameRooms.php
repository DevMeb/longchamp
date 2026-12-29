<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelDocuments;
use App\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Change le numéro de chambres, même louées : tout ou rien, dans l'ordre donné (« 1 → RDC » libère le 1 pour
 * « 2 → 1 »). Les factures du locataire présent prennent le nouveau numéro dans une nouvelle version du PDF,
 * montants inchangés ; sinon l'ancien numéro y désignerait une autre chambre.
 */
class RenameRooms
{
    public function __construct(
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly HotelDocuments $documents,
        private readonly LogActivity $logActivity,
    ) {}

    /**
     * @param  list<array{string, string}>  $renommages  [ancien numéro, nouveau numéro]
     * @return array{chambres: list<array{ancien: string, nouveau: string, zone: string, louee: bool}>, factures: list<string>}
     */
    public function handle(array $renommages, bool $enregistrer): array
    {
        DB::beginTransaction();
        try {
            $resultat = $this->apply($renommages);
        } catch (Throwable $erreur) {
            DB::rollBack();
            throw $erreur;
        }
        // Contrôle seul : tout est défait, et aucun PDF n'est mis en file (afterCommit)
        $enregistrer ? DB::commit() : DB::rollBack();

        return $resultat;
    }

    /**
     * @param  list<array{string, string}>  $renommages
     * @return array{chambres: list<array{ancien: string, nouveau: string, zone: string, louee: bool}>, factures: list<string>}
     */
    private function apply(array $renommages): array
    {
        // Séjours avant les chambres : même ordre de verrouillage que ChangeRoom
        $stays = Stay::query()->whereHas('currentOccupation.room', fn (Builder $query) => $query->whereIn('number', array_column($renommages, 0)))
            ->orderBy('id')->lockForUpdate()->get();
        Room::query()->lockForUpdate()->get();

        $chambres = [];
        foreach ($renommages as [$ancien, $nouveau]) {
            $room = $this->rename($ancien, $nouveau);
            $chambres[] = ['ancien' => $ancien, 'nouveau' => $nouveau, 'zone' => $room->zone->name, 'louee' => $room->currentOccupation !== null];
        }

        return ['chambres' => $chambres, 'factures' => array_merge(...array_values($stays->map($this->updateInvoices(...))->all()))];
    }

    private function rename(string $ancien, string $nouveau): Room
    {
        $room = Room::with('zone', 'currentOccupation')->firstWhere('number', $ancien) ?? throw new RuntimeException("Chambre {$ancien} introuvable.");
        if (preg_match(RoomFile::NUMERO, $nouveau) !== 1) {
            throw new RuntimeException("Numéro « {$nouveau} » incorrect (lettres, chiffres, espaces, 10 caractères au plus).");
        }
        if (Room::where('number', $nouveau)->exists()) {
            throw new RuntimeException("La chambre {$nouveau} existe déjà.");
        }

        $room->update(['number' => $nouveau]);
        $this->logActivity->handle('hotel.chambre.renommee', $room, ['number' => $ancien], ['number' => $nouveau]);

        return $room;
    }

    /** @return list<string> Numéros des factures mises à jour */
    private function updateInvoices(Stay $stay): array
    {
        $numeros = [];
        foreach ($stay->invoices()->valid()->with('lines')->get() as $invoice) {
            $chambre = $this->documents->roomOn($invoice);
            if (($invoice->print_data['chambre'] ?? null) === $chambre) {
                continue;
            }
            if ($invoice->kind === InvoiceKind::Rent) {
                $invoice->lines->sole()->update(['label' => $this->createDueInvoices->label($stay, $invoice->period_start, $invoice->period_end)]);
            }
            $invoice->update(['print_data' => [
                ...$invoice->print_data ?? [],
                'chambre' => $chambre,
                'lignes' => $invoice->lines->map(fn (InvoiceLine $ligne): array => ['libelle' => $ligne->label, 'montant' => Money::formatFull($ligne->amount_cents)])->all(),
                'version' => (int) ($invoice->print_data['version'] ?? 1) + 1,
            ]]);
            ArchiveInvoicePdf::dispatch($invoice)->afterCommit();
            $numeros[] = $invoice->number;
        }

        return $numeros;
    }
}
