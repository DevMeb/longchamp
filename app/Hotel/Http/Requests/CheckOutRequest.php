<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Sortie, ou caution réglée plus tard (sans date). */
class CheckOutRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $sortie = $this->routeIs('hotel.locataires.sortir.store');

        return [
            'date' => [$sortie ? 'required' : 'exclude', 'date_format:Y-m-d'],
            // « plus_tard » : la caution reste à régler, une alerte le rappelle
            'caution' => [$sortie ? 'nullable' : 'required', Rule::in([...array_column(DepositSettlement::cases(), 'value'), ...($sortie ? ['plus_tard'] : [])])],
            'gardee' => ['bail', 'exclude_unless:caution,partially_kept', 'required', $this->montant()],
            'motif' => ['exclude_unless:caution,partially_kept', 'required', 'string', 'max:200'],
            'comment' => ['required', Rule::enum(PaymentMethod::class)],
            'rembourser' => [$sortie ? 'nullable' : 'exclude', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'motif.required' => 'Dites pourquoi vous gardez une partie de la caution.'];
    }

    public function settlement(): ?DepositSettlement
    {
        return DepositSettlement::tryFrom((string) $this->validated('caution'));
    }

    public function refundMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('comment'));
    }

    public function keptCents(): int
    {
        return $this->settlement() === DepositSettlement::PartiallyKept ? $this->cents('gardee') : 0;
    }
}
