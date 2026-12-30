<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\InspectionMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Signer le contrat, ou photographier une page signée sur papier. */
class ContractRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return $this->routeIs('hotel.contrats.papier') ? ['photo' => ['bail', 'required', ...$this->photo()]] : [
            'mode' => ['required', Rule::in([InspectionMode::Screen->value, InspectionMode::Paper->value])],
            'empreinte' => ['required', 'string', 'size:64'],
            'signature' => ['bail', 'required_if:mode,screen', 'nullable', 'file', 'mimetypes:image/png', 'max:1024'],
            // Vide : le locataire signe lui-même
            'tuteur' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'signature.required_if' => 'La signature est vide. Faites signer dans le cadre.',
            'photo.uploaded' => 'La photo n’est pas arrivée. Réessayez.',
            'photo.mimetypes' => 'Prenez une photo (JPEG ou PNG).',
            'photo.max' => 'Cette photo est trop lourde. Reprenez-la.',
        ];
    }
}
