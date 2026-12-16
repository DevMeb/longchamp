<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class OverpaymentRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'choix' => ['required', Rule::enum(OverpaymentDecision::class)],
            // Montant affiché au patron : refusé s'il a changé entre-temps
            'cents' => ['required', 'integer', 'min:1'],
            'comment' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }
}
