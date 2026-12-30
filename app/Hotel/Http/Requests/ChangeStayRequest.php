<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\CafStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Changer le loyer, la chambre ou la situation CAF : chaque route n'utilise que ses champs. */
class ChangeStayRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $date = ['nullable', 'date_format:Y-m-d'];

        return match (true) {
            $this->routeIs('hotel.locataires.loyer.update') => [
                'loyer' => ['bail', 'required', $this->montant()],
                'personnes' => ['required', 'integer', 'between:1,2'],
                'date' => $date,
            ],
            $this->routeIs('hotel.locataires.chambre.update') => [
                'chambre' => ['bail', 'required', 'string', Rule::exists('hotel_rooms', 'number')],
                'loyer' => ['bail', 'required', $this->montant()],
                'date' => $date,
            ],
            default => [
                'caf' => ['required', Rule::enum(CafStatus::class)],
                // Vide : l'application garde le montant qu'elle connaît
                'montant' => ['bail', 'exclude_unless:caf,paid_to_hotel', 'nullable', $this->montant()],
                'solde_caf' => ['bail', 'exclude_unless:caf,paid_to_hotel', 'nullable', $this->montant(zeroPermis: true)],
                'date' => $date,
            ],
        };
    }
}
