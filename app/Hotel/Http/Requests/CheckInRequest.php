<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** « Faire entrer » : arrivée, ou reprise d'un locataire déjà là (deja_la). */
class CheckInRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // Même clé = même formulaire renvoyé (réseau coupé) : le séjour déjà créé est repris
            'cle' => ['required', 'uuid'],
            'chambre' => ['bail', 'required', 'string', Rule::exists('hotel_rooms', 'number')],
            'personne_id' => ['bail', 'nullable', 'integer', Rule::exists('hotel_people', 'id')],
            'prenom' => ['bail', 'required_without:personne_id', 'nullable', 'string', 'max:80'],
            'nom' => ['bail', 'required_without:personne_id', 'nullable', 'string', 'max:80'],
            'telephone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ .()-]+$/'],
            'identite' => ['bail', 'nullable', 'file', 'mimetypes:image/jpeg,image/png', 'max:10240', $this->photoRaisonnable()],
            'personnes' => ['required', 'integer', 'between:1,2'],
            'loyer' => ['bail', 'required', $this->montant()],
            'date' => ['required', 'date_format:Y-m-d'],
            'deja_la' => ['required', 'boolean'],
            'jour' => ['bail', 'required_if:deja_la,true,1', 'nullable', 'integer', 'between:1,31'],
            // Reprise : à jour, doit déjà, ou a payé d'avance
            'solde' => ['bail', 'required_if:deja_la,true,1', 'nullable', Rule::in(['a_jour', 'doit', 'avance'])],
            'solde_montant' => ['bail', 'exclude_if:deja_la,false,0', 'exclude_if:solde,a_jour', 'required_if:solde,doit,avance', 'nullable', $this->montant()],
            'caf' => ['required', Rule::enum(CafStatus::class)],
            // Part de « doit » que la CAF n'a pas encore versée : sans elle, la dette du locataire serait fausse
            'solde_caf' => ['bail', 'exclude_if:deja_la,false,0', 'exclude_unless:solde,doit', 'exclude_unless:caf,paid_to_hotel', 'required', $this->montant(zeroPermis: true)],
            'caf_habituel' => ['bail', 'exclude_if:deja_la,false,0', 'nullable', $this->montant()],
            'caution' => ['bail', 'required', $this->montant(zeroPermis: $this->boolean('deja_la'))],
            'comment' => ['bail', 'required_if:deja_la,false,0', 'nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    /**
     * Une image se décompresse en mémoire (4 octets par point) : 16 millions de points au plus, quelle que soit
     * la taille du fichier. Le téléphone réduit déjà la photo avant l'envoi (utils/photo.ts).
     */
    private function photoRaisonnable(): Closure
    {
        return function (string $champ, mixed $photo, Closure $echec): void {
            $taille = $photo instanceof UploadedFile ? @getimagesize($photo->getPathname()) : false;

            if ($taille === false || $taille[0] * $taille[1] > 16_000_000) {
                $echec('Cette photo est trop grande ou illisible. Reprenez-la.');
            }
        };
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
            'identite.uploaded' => 'La photo n’est pas arrivée. Réessayez.',
            'identite.mimetypes' => 'Prenez une photo (JPEG ou PNG).',
            'identite.max' => 'Cette photo est trop lourde. Reprenez-la.',
        ];
    }
}
