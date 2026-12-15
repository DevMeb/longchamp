<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** « Faire entrer » : arrivée, ou reprise d'un locataire déjà là (deja_la). */
class CheckInRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'chambre' => ['bail', 'required', 'string', Rule::exists('hotel_rooms', 'number')],
            'personne_id' => ['bail', 'nullable', 'integer', Rule::exists('hotel_people', 'id')],
            'prenom' => ['bail', 'required_without:personne_id', 'nullable', 'string', 'max:80'],
            'nom' => ['bail', 'required_without:personne_id', 'nullable', 'string', 'max:80'],
            'telephone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ .()-]+$/'],
            'identite' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png', 'max:10240', 'dimensions:max_width=12000,max_height=12000'],
            'personnes' => ['required', 'integer', 'between:1,2'],
            'loyer' => ['bail', 'required', $this->montant()],
            'date' => ['required', 'date_format:Y-m-d'],
            'deja_la' => ['required', 'boolean'],
            'jour' => ['bail', 'required_if:deja_la,true,1', 'nullable', 'integer', 'between:1,31'],
            'doit' => ['bail', 'required_if:deja_la,true,1', 'nullable', $this->montant(zeroPermis: true)],
            'caf' => ['required', Rule::enum(CafStatus::class)],
            'caution' => ['bail', 'required', $this->montant(zeroPermis: $this->boolean('deja_la'))],
            'comment' => ['bail', 'required_if:deja_la,false,0', 'nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'prenom.required_without' => 'Écrivez le prénom.',
            'nom.required_without' => 'Écrivez le nom.',
            'telephone.regex' => 'Ce numéro de téléphone n’est pas correct.',
            'jour.between' => 'Le jour de paiement va de 1 à 31.',
            'personnes.between' => 'Pas plus de 2 personnes dans une chambre.',
            'identite.*' => 'Prenez une photo (JPEG ou PNG) de moins de 10 Mo.',
        ];
    }
}
