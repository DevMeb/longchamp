<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Suite d'une réservation : caution reçue, faire entrer, annuler. Chaque route n'utilise que ses champs. */
class ReservationRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('hotel.locataires.reservation.entrer') => ['identite' => ['bail', 'nullable', ...$this->photo()]],
            // Comment le loyer déjà payé est rendu
            $this->routeIs('hotel.locataires.reservation.annuler') => ['comment' => ['nullable', Rule::enum(PaymentMethod::class)]],
            default => [],
        };
    }
}
