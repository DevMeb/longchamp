<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;

/**
 * Effet d'un départ à une date sur les factures et le solde. Sert à l'aperçu montré au patron et à la sortie
 * elle-même : les deux ne peuvent pas se contredire.
 *
 * La période entamée reste due. Celles qui commencent le jour du départ ou après n'ont pas lieu d'être :
 * - pas payée, ou payée en partie : annulée (l'argent reçu redevient un trop-perçu) ;
 * - entièrement payée : le patron choisit de la rembourser ou de la garder.
 */
final readonly class DeparturePlan
{
    private function __construct(
        /** @var list<Invoice> */
        public array $toCancel,
        /** @var list<Invoice> */
        public array $prepaid,
        /** Ce que le locataire devra encore, hors part de la CAF. */
        public int $debt,
        public int $fromCaf,
        /** Part que la CAF aurait déjà dû verser : la caution peut la couvrir, au choix du patron. */
        public int $cafLate,
        /** Argent en trop qu'il faudra lui rendre (avance pas utilisée, facture annulée payée en partie). */
        public int $toRefund,
    ) {}

    public static function for(Stay $stay, CarbonImmutable $end): self
    {
        $stay = $stay->replicate()->setRelations([])->forceFill(['id' => $stay->id]);
        $stay->exists = true;
        $stay->load(Standing::RELATIONS);

        $apres = $stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->cancelled_at === null
            && $invoice->kind === InvoiceKind::Rent
            && $invoice->period_start->gte($end)
            // Le mois d'arrivée est toujours dû, même pour un départ le jour même
            && ! $invoice->period_start->equalTo($stay->start_date));
        [$payees, $aAnnuler] = $apres->partition(fn (Invoice $invoice): bool => $invoice->remaining() === 0);

        $stay->setRelation('invoices', $stay->invoices->whereNotIn('id', $aAnnuler->modelKeys())->values());
        $etat = Standing::of($stay);

        return new self(
            toCancel: array_values($aAnnuler->all()),
            prepaid: array_values($payees->all()),
            debt: $etat->fromTenant(),
            fromCaf: $etat->fromCaf,
            cafLate: $etat->cafLate,
            toRefund: $etat->credit + (int) $aAnnuler->sum(fn (Invoice $invoice): int => $invoice->paid()),
        );
    }

    public function prepaidCents(): int
    {
        return array_sum(array_map(fn (Invoice $invoice): int => $invoice->total(), $this->prepaid));
    }
}
