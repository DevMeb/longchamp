<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelDepositSettlement;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\PlanDeparture;
use App\Hotel\Actions\ReopenStay;
use App\Hotel\Actions\SettleDeposit;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\CheckOutRequest;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\DeparturePlan;
use App\Hotel\Services\FrenchDates;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\InspectionDirectory;
use App\Hotel\Services\Standing;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CheckOutController
{
    public function create(Request $request, Stay $stay, InspectionDirectory $inspections): Response
    {
        Gate::authorize('update', $stay);
        abort_unless($stay->status === StayStatus::Active, 404);
        $today = HotelCalendar::today();
        $stay->load('person', 'currentOccupation.room', 'deposit');
        // Départ prévu déjà passé : c'est la date proposée
        $prevu = $stay->planned_end_date?->lt($today) ? $stay->planned_end_date : null;

        return Inertia::render('Hotel/Sortir', [
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'prenom' => $stay->person->first_name,
            'chambre' => $stay->currentOccupation?->room->number,
            'caution_cents' => $stay->deposit?->settlement === null ? $stay->deposit?->amount_cents : null,
            'aujourdhui' => $today->toDateString(),
            'etat_des_lieux' => $inspections->exitOf($stay),
            'prevu' => $prevu?->toDateString(),
            'apercu' => fn (): array => $this->preview($stay, $this->date($request->string('date')->toString()) ?? $prevu ?? $today),
        ]);
    }

    public function store(CheckOutRequest $request, Stay $stay, CheckOut $checkOut, PlanDeparture $planDeparture): RedirectResponse
    {
        $date = $request->day('date') ?? HotelCalendar::today();
        if ($date->gt(HotelCalendar::today())) {
            $planDeparture->handle($stay, $date);

            return redirect()->route('hotel.locataires.show', $stay)->with('success', 'Départ prévu le '.FrenchDates::full($date).'. La chambre reste occupée jusque-là.');
        }

        $checkOut->handle($stay, $date, $request->settlement(), $request->refundMethod(), $request->keptCents(), $request->validated('motif'), $request->validated('rembourser') === null ? null : $request->boolean('rembourser'));

        return redirect()->route('hotel.locataires.sortir.termine', $stay);
    }

    public function done(Stay $stay, InspectionDirectory $inspections): Response
    {
        Gate::authorize('view', $stay);
        abort_unless($stay->status === StayStatus::Ended, 404);
        $caution = $stay->deposit;
        $stay->load(Standing::RELATIONS);

        return Inertia::render('Hotel/SortirTermine', [
            'sejour' => $stay->id,
            'prenom' => $stay->person->first_name,
            'chambre' => $stay->occupations()->with('room')->orderByDesc('from_date')->orderByDesc('id')->first()?->room->number,
            'a_rendre_cents' => $stay->undecidedCredit(),
            // La caution n'a pas toujours suffi : il part en devant encore
            'doit_cents' => Standing::of($stay)->fromTenant(),
            'etat_des_lieux' => $inspections->exitOf($stay),
            'caution' => $caution === null ? null : [
                'choix' => $caution->settlement?->value,
                'rendue_cents' => $caution->returned_cents,
                'gardee_cents' => $caution->kept_cents,
            ],
        ]);
    }

    public function cancelPlan(Stay $stay, PlanDeparture $planDeparture): RedirectResponse
    {
        Gate::authorize('update', $stay);
        $planDeparture->handle($stay, null);

        return redirect()->route('hotel.locataires.show', $stay)->with('success', 'Départ annulé.');
    }

    public function reopen(Stay $stay, ReopenStay $reopenStay): RedirectResponse
    {
        Gate::authorize('update', $stay);
        $reopenStay->handle($stay);

        return redirect()->route('hotel.locataires.show', $stay)->with('success', 'Sortie annulée : tout est remis comme avant.');
    }

    public function settleDeposit(CheckOutRequest $request, Stay $stay, SettleDeposit $settleDeposit): RedirectResponse
    {
        // Tant qu'il est là, la caution se règle avec la sortie
        abort_unless($stay->status === StayStatus::Ended, 404);
        $settleDeposit->handle($stay, $request->settlement() ?? DepositSettlement::Returned, $request->refundMethod(), $request->keptCents(), $request->validated('motif'));

        return redirect()->route('hotel.locataires.show', $stay)->with('success', 'Caution réglée.');
    }

    public function cancelDepositSettlement(Stay $stay, CancelDepositSettlement $cancel): RedirectResponse
    {
        Gate::authorize('update', $stay);
        $cancel->handle($stay);

        return redirect()->route('hotel.locataires.show', $stay)->with('success', 'La caution est de nouveau à régler.');
    }

    /** @return array<string, mixed> Ce que fera la sortie à cette date */
    private function preview(Stay $stay, CarbonImmutable $date): array
    {
        $plan = DeparturePlan::for($stay, $date);

        return [
            'date' => FrenchDates::full($date),
            'futur' => $date->gt(HotelCalendar::today()),
            'doit_cents' => $plan->debt,
            'caf_cents' => $plan->fromCaf,
            'caf_retard_cents' => $plan->cafLate,
            'a_rendre_cents' => $plan->toRefund,
            'annulees' => array_map(fn (Invoice $invoice): string => $invoice->number, $plan->toCancel),
            'paye_avance_cents' => $plan->prepaidCents(),
        ];
    }

    private function date(string $texte): ?CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) === 1 && strtotime($texte) !== false ? CarbonImmutable::parse($texte, 'UTC') : null;
    }
}
