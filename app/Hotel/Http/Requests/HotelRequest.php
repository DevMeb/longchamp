<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Models\Stay;
use App\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Base des formulaires de l'hôtel : droit d'accès, montants et dates lus au même endroit. */
abstract class HotelRequest extends FormRequest
{
    /** Au-delà, c'est une faute de frappe : 20 000 €. */
    private const int MAXIMUM_CENTS = 2_000_000;

    public function authorize(): bool
    {
        return $this->user()?->can('update', Stay::class) ?? false;
    }

    /** Montant tapé au clavier. $zeroPermis : « 0 » est une réponse (ce qu'il doit déjà). */
    protected function montant(bool $zeroPermis = false): Closure
    {
        return function (string $champ, mixed $valeur, Closure $echec) use ($zeroPermis): void {
            $cents = is_string($valeur) ? Money::parse($valeur) : null;

            if ($cents === null || ($cents === 0 && ! $zeroPermis)) {
                $echec('Écrivez un montant, par exemple 450 ou 450,50.');
            } elseif ($cents > self::MAXIMUM_CENTS) {
                $echec('Ce montant semble trop élevé.');
            }
        };
    }

    public function cents(string $champ): int
    {
        return (int) Money::parse((string) $this->validated($champ));
    }

    public function day(string $champ): ?CarbonImmutable
    {
        $valeur = $this->validated($champ);

        return is_string($valeur) && $valeur !== '' ? CarbonImmutable::parse($valeur, 'UTC') : null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'Cette réponse manque.',
            'required_if' => 'Cette réponse manque.',
            'date_format' => 'Cette date n’est pas correcte.',
        ];
    }
}
