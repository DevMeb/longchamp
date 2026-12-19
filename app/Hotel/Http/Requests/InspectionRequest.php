<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\ItemState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Changements d'un état des lieux, envoyés un par un par l'écran. */
class InspectionRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('hotel.etat_lieux.update') => ['cles' => ['required', 'integer', 'between:0,10']],
            $this->routeIs('hotel.etat_lieux.element') => [
                'etat' => ['required', Rule::enum(ItemState::class)],
                'remarque' => ['nullable', 'string', 'max:300'],
            ],
            default => ['photo' => ['bail', 'required', ...$this->photo()]],
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'cles.integer' => 'Écrivez un nombre de clés, de 0 à 10.',
            'cles.between' => 'Écrivez un nombre de clés, de 0 à 10.',
            'remarque.max' => 'Cette remarque est trop longue : 300 lettres au plus.',
            'photo.uploaded' => 'La photo n’est pas arrivée. Réessayez.',
            'photo.mimetypes' => 'Prenez une photo (JPEG ou PNG).',
            'photo.max' => 'Cette photo est trop lourde. Reprenez-la.',
        ];
    }
}
