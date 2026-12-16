<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelRefund;
use App\Hotel\Actions\DecideOverpayment;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Http\Requests\OverpaymentRequest;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class OverpaymentController
{
    public function store(OverpaymentRequest $request, Stay $stay, DecideOverpayment $decideOverpayment): RedirectResponse
    {
        $choix = OverpaymentDecision::from((string) $request->validated('choix'));
        $decideOverpayment->handle($stay, $choix, (int) $request->validated('cents'), PaymentMethod::tryFrom((string) $request->validated('comment')) ?? PaymentMethod::Cash);

        return redirect()->route('hotel.locataires.show', $stay)
            ->with('success', $choix === OverpaymentDecision::Keep ? 'Cet argent sera déduit des prochains loyers.' : 'C’est noté : argent rendu.');
    }

    public function cancelRefund(Refund $refund, CancelRefund $cancelRefund): RedirectResponse
    {
        Gate::authorize('update', $refund);
        $cancelRefund->handle($refund);

        return redirect()->route('hotel.locataires.show', $refund->stay_id)->with('success', 'Remboursement annulé.');
    }
}
