<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelPayment;
use App\Hotel\Actions\RecordPayment;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Http\Requests\PaymentRequest;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\Standing;
use App\Hotel\Services\TenantDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController
{
    public function __construct(private readonly TenantDirectory $directory) {}

    /** « Encaisser » : tous les présents, plus le locataire demandé s'il est parti. */
    public function create(Request $request): Response
    {
        Gate::authorize('create', Payment::class);
        $choisi = $request->integer('locataire') ?: null;
        $sejours = $this->presentAnd($choisi);

        return Inertia::render('Hotel/Encaisser', [
            'locataires' => $sejours->map(fn (Stay $stay): array => [...$this->directory->row($stay), 'prenom' => $stay->person->first_name, 'factures' => $this->directory->toPay($stay)])->values(),
            'choisi' => $choisi,
            'facture' => $request->integer('facture') ?: null,
            'cle' => (string) Str::uuid(),
            'aujourdhui' => HotelCalendar::today()->toDateString(),
        ]);
    }

    /** « La CAF a payé » : ceux dont la CAF paie l'hôtel, ou dont le dossier est en cours. */
    public function createCaf(Request $request): Response
    {
        Gate::authorize('create', Payment::class);
        $today = HotelCalendar::today();
        $choisi = $request->integer('locataire') ?: null;

        return Inertia::render('Hotel/VersementCaf', [
            'locataires' => $this->presentAnd($choisi)
                ->filter(fn (Stay $stay): bool => $stay->id === $choisi || in_array($stay->cafStatusOn($today), [CafStatus::PaidToHotel, CafStatus::Pending], true)
                    // Changement déjà noté, qui commence avec la prochaine facture
                    || $stay->cafStatuses->last()?->status === CafStatus::PaidToHotel)
                ->map(fn (Stay $stay): array => [
                    ...$this->directory->row($stay),
                    'habituel_cents' => $stay->usualCafAmount(),
                    'en_cours' => $stay->cafStatusOn($today) === CafStatus::Pending,
                ])->values(),
            'choisi' => $choisi,
            'cle' => (string) Str::uuid(),
            'aujourdhui' => HotelCalendar::today()->toDateString(),
        ]);
    }

    /** @return Collection<int, Stay> Les présents, plus le locataire demandé s'il est parti (dette, dernier versement CAF) */
    private function presentAnd(?int $choisi): Collection
    {
        $sejours = $this->directory->present();
        if ($choisi !== null && ! $sejours->contains('id', $choisi)) {
            $sejours->push(Stay::with(['person', 'occupations.room', ...Standing::RELATIONS])->findOrFail($choisi));
        }

        return $sejours;
    }

    public function store(PaymentRequest $request, Stay $stay, RecordPayment $recordPayment): RedirectResponse
    {
        $payment = $recordPayment->handle(
            $stay,
            $request->payerKind(),
            $request->cents('montant'),
            $request->paymentMethod(),
            $request->day('date'),
            // L'écran annonce l'avance avant « Enregistrer » ; pour la CAF, le patron choisit ensuite
            keepSurplus: $request->payerKind() === PayerKind::Tenant,
            submissionKey: (string) $request->validated('cle'),
            invoice: $request->invoice(),
        );

        return redirect()->route('hotel.paiements.show', $payment);
    }

    /** « C'est noté ! » */
    public function show(Payment $payment): Response
    {
        Gate::authorize('view', $payment);
        $stay = Stay::with(['person', ...Standing::RELATIONS])->findOrFail($payment->stay_id);
        $etat = Standing::of($stay);

        return Inertia::render('Hotel/PaiementNote', [
            'paiement' => $this->directory->payment($payment),
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'prenom' => $stay->person->first_name,
            'solde_cents' => $etat->balance,
            'avance_cents' => $etat->credit - $etat->undecided,
            'a_decider_cents' => $etat->undecided,
        ]);
    }

    public function cancel(Payment $payment, CancelPayment $cancelPayment): RedirectResponse
    {
        Gate::authorize('update', $payment);
        $cancelPayment->handle($payment);

        return redirect()->route('hotel.locataires.show', $payment->stay_id)->with('success', 'Paiement annulé.');
    }
}
