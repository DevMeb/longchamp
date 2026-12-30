<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\InspectionMode;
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
            $this->routeIs('hotel.etat_lieux.update') => [
                'cles' => ['required_without:badges', 'integer', 'between:0,10'],
                'badges' => ['required_without:cles', 'integer', 'between:0,10'],
            ],
            $this->routeIs('hotel.etat_lieux.sortie') => ['occupation' => ['nullable', 'integer', Rule::exists('hotel_stay_rooms', 'id')->where('stay_id', $this->route('stay')?->id)]],
            $this->routeIs('hotel.etat_lieux.element') => [
                'etat' => ['required', Rule::enum(ItemState::class)],
                'remarque' => ['nullable', 'string', 'max:300'],
            ],
            $this->routeIs('hotel.etat_lieux.terminer') => [
                'mode' => ['required', Rule::enum(InspectionMode::class)],
                'empreinte' => ['required', 'string', 'size:64'],
                'signature' => ['bail', 'required_if:mode,screen', 'nullable', 'file', 'mimetypes:image/png', 'max:1024'],
                'motif' => ['required_if:mode,refused', 'nullable', 'string', 'max:300'],
            ],
            $this->routeIs('hotel.etat_lieux.photos.store') => ['cle' => ['required', 'string', 'regex:/^[a-z0-9]{30}$/'], 'photo' => ['bail', 'required', ...$this->photo()]],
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
            'badges.integer' => 'Écrivez un nombre de badges, de 0 à 10.',
            'badges.between' => 'Écrivez un nombre de badges, de 0 à 10.',
            'remarque.max' => 'Cette remarque est trop longue : 300 lettres au plus.',
            'signature.required_if' => 'La signature est vide. Faites signer dans le cadre.',
            'motif.required_if' => 'Dites pourquoi le locataire ne signe pas.',
            'motif.max' => 'Ce motif est trop long : 300 lettres au plus.',
            'photo.uploaded' => 'La photo n’est pas arrivée. Réessayez.',
            'photo.mimetypes' => 'Prenez une photo (JPEG ou PNG).',
            'photo.max' => 'Cette photo est trop lourde. Reprenez-la.',
        ];
    }
}
