<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Invoice;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class PaymentRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'qui' => ['required', Rule::in([PayerKind::Tenant->value, PayerKind::Caf->value])],
            'montant' => ['bail', 'required', $this->montant()],
            'comment' => ['bail', 'required_if:qui,tenant', 'nullable', Rule::enum(PaymentMethod::class)],
            // Vide = aujourd'hui
            'date' => ['bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.HotelCalendar::today()->toDateString(), 'after:'.HotelCalendar::today()->subYear()->toDateString()],
            // Vide = la plus ancienne d'abord. Jamais pour la CAF, qui raisonne en mois civils
            'facture' => ['bail', 'exclude_unless:qui,tenant', 'nullable', 'integer', Rule::exists('hotel_invoices', 'id')->where('stay_id', $this->route('stay')?->id)],
            'cle' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'date.before_or_equal' => 'Cette date est dans le futur.',
            'date.after' => 'Cette date est trop ancienne.',
        ];
    }

    public function invoice(): ?Invoice
    {
        return $this->validated('facture') === null ? null : Invoice::findOrFail((int) $this->validated('facture'));
    }

    public function payerKind(): PayerKind
    {
        return PayerKind::from((string) $this->validated('qui'));
    }

    /** La CAF paie toujours par virement. */
    public function paymentMethod(): PaymentMethod
    {
        return $this->payerKind() === PayerKind::Caf ? PaymentMethod::Transfer : PaymentMethod::from((string) $this->validated('comment'));
    }
}
