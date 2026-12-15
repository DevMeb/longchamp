<?php

namespace App\Hotel\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/** Corriger le montant, ou annuler avec un motif. */
class InvoiceRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return $this->routeIs('hotel.factures.annuler')
            ? ['motif' => ['required', 'string', 'max:200']]
            : ['montant' => ['bail', 'required', $this->montant()]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'motif.required' => 'Dites pourquoi vous annulez cette facture.'];
    }
}
