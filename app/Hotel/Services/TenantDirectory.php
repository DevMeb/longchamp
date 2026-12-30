<?php

namespace App\Hotel\Services;

use App\Documents\Models\Document;
use App\Hotel\Actions\ReopenStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Contact;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Données des listes de locataires et de la fiche. Dans les listes : prénom et initiale seulement. */
class TenantDirectory
{
    public function __construct(
        private readonly InspectionDirectory $inspections,
        private readonly ContractDirectory $contracts,
    ) {}

    /** @return Collection<int, Stay> Séjours présents, par numéro de chambre */
    public function present(): Collection
    {
        return Stay::query()->where('status', StayStatus::Active)
            ->with(['person', 'currentOccupation.room.zone', ...Standing::RELATIONS])->get()
            ->sortBy(fn (Stay $stay): string => $stay->currentOccupation->room->number ?? '', SORT_NATURAL)->values();
    }

    /** @return Collection<int, Stay> Séjours terminés, le plus récent d'abord */
    public function gone(): Collection
    {
        return Stay::query()->where('status', StayStatus::Ended)
            ->with(['person', 'occupations.room', ...Standing::RELATIONS])->orderByDesc('end_date')->orderByDesc('id')->get();
    }

    /** @return list<array<string, mixed>> « On attend de l'argent » : présents en retard, puis partis qui doivent */
    public function owing(): array
    {
        return array_values($this->present()->concat($this->gone())
            ->map($this->row(...))
            ->filter(fn (array $ligne): bool => $ligne['retard_cents'] + $ligne['caf_retard_cents'] > 0)
            ->all());
    }

    /** Nombre de loyers à encaisser dans les 7 jours (échéance d'aujourd'hui comprise). */
    public function dueThisWeek(): int
    {
        $today = HotelCalendar::today();

        return Invoice::valid()->whereNot('kind', InvoiceKind::Extra)->with(Invoice::POUR_CALCULS)
            ->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $today->addDays(6))->get()
            ->filter(fn (Invoice $invoice): bool => $invoice->remaining() > 0)->count();
    }

    /** @return array<string, mixed> Ligne d'une liste */
    public function row(Stay $stay): array
    {
        $etat = Standing::of($stay);
        $reserve = $stay->status === StayStatus::Planned;
        $parti = ! $reserve && $stay->status !== StayStatus::Active;
        $chambre = ($parti ? $stay->occupations->sortBy('from_date')->last() : $stay->currentOccupation)?->room->number;

        return [
            'id' => $stay->id,
            'nom' => $stay->person->shortName(),
            'chambre' => $chambre,
            'parti' => $parti,
            'reserve' => $reserve,
            'detail' => match (true) {
                $reserve => 'Arrive le '.FrenchDates::full($stay->start_date),
                $stay->status === StayStatus::Cancelled => 'Entrée annulée',
                $parti => 'Parti le '.($stay->end_date === null ? '?' : FrenchDates::full($stay->end_date)).($chambre === null ? '' : " · ch. {$chambre}"),
                default => 'Depuis '.$stay->start_date->locale('fr')->isoFormat('MMMM YYYY'),
            },
            'retard_cents' => $parti ? $etat->fromTenant() : $etat->late,
            'a_payer_cents' => $etat->fromTenant(),
            'caf_cents' => $etat->fromCaf,
            'caf_retard_cents' => $etat->cafLate,
        ];
    }

    /**
     * Écran Locataires seulement : le patron les connaît surtout par leur nom de famille.
     *
     * @return array<string, mixed>
     */
    public function rowWithFullName(Stay $stay): array
    {
        return [...$this->row($stay), 'nom' => Str::upper($stay->person->last_name).' '.$stay->person->first_name];
    }

    /** @return array<string, mixed> Fiche d'un locataire */
    public function sheet(Stay $stay): array
    {
        $stay->load(['person', 'occupations.room.zone', 'deposit', ...Standing::RELATIONS]);
        $stay->invoices->each->setRelation('stay', $stay);
        $today = HotelCalendar::today();
        $etat = Standing::of($stay);
        $loyer = $stay->rentOn($today) ?? $stay->rents->first();
        $occupation = $stay->occupations->sortBy([['from_date', 'asc'], ['id', 'asc']])->last();
        $caf = $stay->cafStatusOn($today);
        $habituel = $caf === CafStatus::PaidToHotel ? $stay->usualCafAmount() : null;
        $courante = $stay->invoices->last(fn (Invoice $f): bool => $f->cancelled_at === null && $f->kind === InvoiceKind::Rent && $f->period_start->lte($today))
            ?? $stay->invoices->first(fn (Invoice $f): bool => $f->cancelled_at === null && $f->kind === InvoiceKind::Rent);
        $prochainLoyer = $stay->rents->last();

        return [
            ...$this->row($stay),
            'prenom' => $stay->person->first_name,
            'nom_complet' => $stay->person->fullName(),
            'telephone' => $stay->person->phone,
            'zone' => $occupation?->room->zone->name,
            'depart_prevu' => $stay->status === StayStatus::Active && $stay->planned_end_date !== null ? FrenchDates::full($stay->planned_end_date) : null,
            'sortie_annulable' => ReopenStay::isPossible($stay),
            'caution' => $stay->deposit === null ? null : [
                'cents' => $stay->deposit->amount_cents,
                'choix' => $stay->deposit->settlement?->value,
                'rendue_cents' => $stay->deposit->returned_cents,
                'gardee_cents' => $stay->deposit->kept_cents,
                'motif' => $stay->deposit->kept_reason,
            ],
            'tuteur' => $stay->guardian === null ? null : [
                'nom' => $stay->guardian->name,
                'telephone' => $stay->guardian->phone,
                'adresses' => $stay->recipients->map(fn (Contact $contact): array => ['nom' => $contact->name, 'email' => $contact->email])->all(),
            ],
            'caf' => $caf->value,
            'solde_cents' => $etat->balance,
            'trop_percu_cents' => $etat->credit,
            'a_decider_cents' => $etat->undecided,
            'loyer' => [
                'cents' => $loyer?->amount_cents,
                'personnes' => $loyer?->occupants,
                'jour' => $stay->billing_day,
                'arrivee' => FrenchDates::full($stay->start_date),
                'caf_habituel_cents' => $habituel,
                'part_habituelle_cents' => $habituel === null || $loyer === null ? null : max(0, $loyer->amount_cents - $habituel),
                'prevu' => $prochainLoyer !== null && $prochainLoyer->effective_from->gt($today)
                    ? ['cents' => $prochainLoyer->amount_cents, 'des' => FrenchDates::full($prochainLoyer->effective_from)]
                    : null,
            ],
            'ce_mois' => $courante === null ? null : [
                'periode' => FrenchDates::period($courante->period_start, $courante->period_end),
                'loyer_cents' => $courante->total(),
                'locataire_cents' => $courante->paid() - $courante->paid(PayerKind::Caf),
                'caf_cents' => $courante->paid(PayerKind::Caf),
                'reste_cents' => $courante->remaining(),
            ],
            'paiements' => $stay->payments->reverse()->map(fn (Payment $p): array => $this->payment($p))->values()->all(),
            'remboursements' => Refund::where('stay_id', $stay->id)->whereNot('reason', Refund::CAUTION)->whereNull('cancelled_at')->orderByDesc('id')->get()
                ->map(fn (Refund $r): array => ['id' => $r->id, 'cents' => $r->amount_cents, 'date' => FrenchDates::full($r->refunded_on)])->all(),
            'depot' => $stay->deposit?->number === null ? null : $this->depositRow($stay->deposit->setRelation('stay', $stay)),
            'factures' => $stay->invoices->reverse()->map(fn (Invoice $f): array => $this->invoiceRow($f))->values()->all(),
            'etat_des_lieux' => $this->inspections->forStay($stay),
            'sortie' => $this->inspections->exitOf($stay),
            'contrats' => $stay->contracts->reverse()->map(fn (Contract $contrat): array => $this->contracts->row($contrat))->values()->all(),
            // Texte pas encore validé : seulement le projet à lire
            'contrat_valide' => ContractText::isValidated(),
            'attestations' => $stay->certificates->reverse()->map(fn (Document $attestation): array => [
                'id' => $attestation->id, 'date' => FrenchDates::full(CarbonImmutable::parse($attestation->generated_at)->setTimezone(config('site.timezone'))),
            ])->values()->all(),
            'identite' => Document::where(['type' => 'identite', 'documentable_type' => $stay->person->getMorphClass(), 'documentable_id' => $stay->person_id])->exists(),
        ];
    }

    /** @return array<string, mixed> */
    public function payment(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'cents' => $payment->amount_cents,
            'qui' => match ($payment->payer_kind) {
                PayerKind::Caf => 'CAF',
                PayerKind::Deposit => 'Caution gardée',
                PayerKind::OpeningAdvance => 'Avant l’appli',
                default => 'Locataire',
            },
            'comment' => match ($payment->method) {
                PaymentMethod::Cash => 'Espèces',
                PaymentMethod::Transfer => 'Virement',
                null => null,
            },
            'date' => FrenchDates::full($payment->received_on),
            'caution' => $payment->payer_kind === PayerKind::Deposit,
            'annule' => $payment->cancelled_at !== null,
            'recu' => $payment->receipt_number,
        ];
    }

    /** @return array{id: int, numero: string|null, nom: string, chambre: string|null, cents: int, date: string, etat: 'a_payer'|'solde'|'annule'} Demande de dépôt de garantie, dans une liste */
    public function depositRow(Deposit $deposit): array
    {
        return [
            'id' => $deposit->id,
            'numero' => $deposit->number,
            'nom' => $deposit->stay->person->shortName(),
            'chambre' => $deposit->stay->occupations->sortBy([['from_date', 'asc'], ['id', 'asc']])->first()?->room->number,
            'cents' => $deposit->amount_cents,
            'date' => $deposit->received_on === null ? 'avant le '.FrenchDates::full($deposit->stay->start_date) : FrenchDates::full($deposit->received_on),
            'etat' => match (true) {
                $deposit->cancelled_at !== null => 'annule',
                $deposit->received_on === null => 'a_payer',
                default => 'solde',
            },
        ];
    }

    /**
     * Factures où il reste une part du locataire, de la plus ancienne à la plus récente : le choix de « Encaisser ».
     *
     * @return list<array{id: int, titre: string, numero: string, a_payer_cents: int}>
     */
    public function toPay(Stay $stay): array
    {
        $etat = Standing::of($stay);

        return array_values($stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->remaining() > 0 && $etat->tenantPartOf($invoice) > 0)
            ->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'titre' => $this->invoiceTitle($invoice),
                'numero' => $invoice->number,
                'a_payer_cents' => $etat->tenantPartOf($invoice),
            ])->all());
    }

    private function invoiceTitle(Invoice $invoice): string
    {
        return match ($invoice->kind) {
            InvoiceKind::OpeningBalance => 'Reste dû avant l’appli',
            InvoiceKind::Extra => 'Divers du '.FrenchDates::full($invoice->period_start),
            default => ucfirst($invoice->period_start->locale('fr')->isoFormat('MMMM YYYY')),
        };
    }

    /** @return array<string, mixed> Ligne d'une liste de factures */
    public function invoiceRow(Invoice $invoice): array
    {
        $today = HotelCalendar::today();
        $occupation = $invoice->stay->occupations->sortBy([['from_date', 'asc'], ['id', 'asc']])
            ->last(fn (StayRoom $ligne): bool => $ligne->from_date->lte($invoice->period_start)) ?? $invoice->stay->occupations->first();

        return [
            'id' => $invoice->id,
            'numero' => $invoice->number,
            'nom' => $invoice->stay->person->shortName(),
            'chambre' => $occupation?->room->number,
            'titre' => $this->invoiceTitle($invoice),
            'sorte' => match ($invoice->kind) {
                InvoiceKind::OpeningBalance => 'Reste dû avant l’appli',
                InvoiceKind::Extra => 'Divers : perte ou dégât',
                default => 'Loyer du '.FrenchDates::day($invoice->period_start).' au '.FrenchDates::day($invoice->period_end),
            },
            'periode' => $invoice->kind === InvoiceKind::OpeningBalance || $invoice->kind === InvoiceKind::Extra ? null : FrenchDates::period($invoice->period_start, $invoice->period_end),
            'echeance' => FrenchDates::day($invoice->due_date),
            'total_cents' => $invoice->total(),
            'reste_cents' => $invoice->remaining(),
            'caf_cents' => $invoice->paid(PayerKind::Caf),
            'etat' => match (true) {
                $invoice->cancelled_at !== null => 'annulee',
                $invoice->remaining() === 0 => 'payee',
                Standing::of($invoice->stay)->waitsOnlyForCaf($invoice) => 'caf',
                $invoice->isLate($today) => 'retard',
                default => 'a_payer',
            },
        ];
    }
}
