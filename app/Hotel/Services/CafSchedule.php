<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Settings\Models\Establishment;
use Carbon\CarbonImmutable;

/**
 * Versements de la CAF attendus et reçus pour un séjour, mois par mois. Séjour à charger avec Standing::RELATIONS.
 *
 * La CAF verse après coup, vers le 5 du mois suivant. Chaque versement reçu solde le mois attendu le plus ancien :
 * un versement arrivé (ou noté) en retard ne fait donc pas disparaître l'attente du mois d'après. Un rappel, plus
 * gros que d'habitude, solde plusieurs mois.
 */
final readonly class CafSchedule
{
    /** La CAF verse parfois un peu avant la fin du mois. */
    private const int JOURS_D_AVANCE = 5;

    /** Écart accepté pour reconnaître un multiple du montant d'habitude. */
    private const float ECART = 0.15;

    private function __construct(
        /** Montant « d'habitude », pour un mois : le plus récent entre le dernier versement et celui écrit par le patron, sinon donné à la reprise. */
        public ?int $usual,
        /** @var list<array{invoice: Invoice, limit: CarbonImmutable, amount: int}> Mois sans versement, du plus ancien au plus récent */
        public array $unpaid,
    ) {}

    public static function of(Stay $stay): self
    {
        $attendus = self::expectedMonths($stay);
        $habituel = $stay->opening_caf_cents;

        $versements = $stay->payments->filter(fn (Payment $payment): bool => $payment->cancelled_at === null && $payment->payer_kind === PayerKind::Caf);
        $ecrit = $stay->usual_caf_cents;
        foreach ($versements as $versement) {
            if ($ecrit !== null && self::arrivedAfter($versement, $stay->usual_caf_set_at)) {
                [$habituel, $ecrit] = [$ecrit, null];
            }
            $possibles = count(array_filter($attendus, fn (array $mois): bool => $mois['from']->lte($versement->received_on)));
            $loyer = (int) ($stay->rentOn($versement->received_on) ?? $stay->rents->first())?->amount_cents;
            $mois = max(1, min(self::monthsIn($versement->amount_cents, $habituel, $loyer, $possibles), $possibles));
            $attendus = array_slice($attendus, min($mois, $possibles));

            $parMois = intdiv($versement->amount_cents, $mois);
            $habituel = $parMois <= $loyer ? $parMois : $habituel;
        }

        $habituel = $ecrit ?? $habituel;

        return new self($habituel, array_map(fn (array $mois): array => [
            'invoice' => $mois['invoice'], 'limit' => $mois['limit'], 'amount' => $mois['amount'] ?? (int) $habituel,
        ], $attendus));
    }

    /** Versement reçu après le montant écrit par le patron ; le même jour, l'ordre de saisie décide. */
    private static function arrivedAfter(Payment $versement, ?CarbonImmutable $ecritLe): bool
    {
        if ($ecritLe === null) {
            return true;
        }
        $jour = $ecritLe->setTimezone(config('site.timezone'))->toDateString();
        $recu = $versement->received_on->toDateString();

        return $recu > $jour || ($recu === $jour && $versement->created_at?->gte($ecritLe) === true);
    }

    /** Combien de mois paie ce versement ? Un rappel est un multiple du montant d'habitude, ou dépasse le loyer. */
    private static function monthsIn(int $cents, ?int $habituel, int $loyer, int $possibles): int
    {
        if ($habituel === null || $habituel <= 0) {
            return $cents > $loyer ? $possibles : 1;
        }
        $rapport = $cents / $habituel;

        // 100 € puis 280 € : l'APL a augmenté, ce n'est pas un rappel
        return $cents > $loyer || abs($rapport - round($rapport)) <= self::ECART ? (int) round($rapport) : 1;
    }

    /**
     * Un versement par facture de loyer quand la CAF paie l'hôtel, sauf le mois d'arrivée (carence). À la reprise
     * d'un locataire, s'y ajoute la part de son solde que la CAF n'a pas encore versée, si le patron en a noté une.
     *
     * « from » : un versement compte à partir de ce jour. « amount » vide : montant d'habitude.
     *
     * @return list<array{invoice: Invoice, from: CarbonImmutable, limit: CarbonImmutable, amount: int|null}>
     */
    private static function expectedMonths(Stay $stay): array
    {
        $marge = Establishment::current()->caf_late_day;
        $mois = [];
        $precedent = null;
        foreach ($stay->invoices->whereNull('cancelled_at')->sortBy([['period_start', 'asc'], ['id', 'asc']]) as $invoice) {
            if ($invoice->kind === InvoiceKind::OpeningBalance && $stay->opening_caf_due_cents > 0) {
                $reprise = $invoice->period_start;
                $precedent = $reprise->day <= $marge ? $reprise->startOfMonth() : $reprise->startOfMonth()->addMonth();
                // Plusieurs mois de retard de la CAF : autant de versements possibles
                $nombre = max(1, (int) round($stay->opening_caf_due_cents / max(1, $stay->opening_caf_cents ?? $stay->opening_caf_due_cents)));
                for ($i = 0; $i < $nombre; $i++) {
                    $part = intdiv($stay->opening_caf_due_cents, $nombre) + ($i === 0 ? $stay->opening_caf_due_cents % $nombre : 0);
                    $mois[] = ['invoice' => $invoice, 'from' => $reprise->startOfMonth(), 'limit' => $precedent->setDay($marge), 'amount' => $part];
                }

                continue;
            }
            if ($invoice->kind !== InvoiceKind::Rent
                || $invoice->period_start->equalTo($stay->start_date)
                || $stay->cafStatusOn($invoice->period_start) !== CafStatus::PaidToHotel) {
                continue;
            }
            $du = $invoice->period_start->startOfMonth()->addMonth();
            // Jamais deux versements le même mois : reste dû à la reprise et première facture, par exemple
            if ($precedent !== null && $du->lte($precedent)) {
                $du = $precedent->addMonth();
            }
            $mois[] = ['invoice' => $invoice, 'from' => $du->subDays(self::JOURS_D_AVANCE), 'limit' => $du->setDay($marge), 'amount' => null];
            $precedent = $du;
        }

        return $mois;
    }
}
