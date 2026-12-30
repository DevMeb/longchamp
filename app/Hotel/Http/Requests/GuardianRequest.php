<?php

namespace App\Hotel\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class GuardianRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'nom' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:60', 'regex:/^[0-9+ .\/()-]+$/'],
            'adresses' => ['array', 'max:6'],
            'adresses.*.nom' => ['nullable', 'string', 'max:120'],
            'adresses.*.email' => ['required', 'email', 'max:180', 'distinct:ignore_case'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'telephone.regex' => 'Ce numéro de téléphone n’est pas correct.',
            'adresses.max' => 'Pas plus de 6 adresses : retirez celles qui ne le concernent pas.',
            'adresses.*.email.required' => 'Écrivez l’adresse e-mail.',
            'adresses.*.email.email' => 'Cette adresse e-mail n’est pas correcte.',
            'adresses.*.email.distinct' => 'Cette adresse est déjà dans la liste.',
        ];
    }

    /** @return list<array{nom: string, email: string}> */
    public function adresses(): array
    {
        return array_values(array_map(
            fn (array $ligne): array => ['nom' => trim((string) ($ligne['nom'] ?? '')) ?: (string) $ligne['email'], 'email' => mb_strtolower(trim((string) $ligne['email']))],
            (array) $this->validated('adresses', []),
        ));
    }
}
