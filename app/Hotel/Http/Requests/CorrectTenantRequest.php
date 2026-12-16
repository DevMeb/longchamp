<?php

namespace App\Hotel\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class CorrectTenantRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['required', 'string', 'max:80'],
            'telephone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ .\/()-]+$/'],
            'caution' => ['nullable', $this->montant(zeroPermis: true)],
            'jour' => ['nullable', 'integer', 'between:1,31'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'telephone.regex' => 'Ce numéro de téléphone n’est pas correct.'];
    }
}
