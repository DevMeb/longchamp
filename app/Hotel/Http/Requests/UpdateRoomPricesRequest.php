<?php

namespace App\Hotel\Http\Requests;

use App\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomPricesRequest extends FormRequest
{
    private const int MAXIMUM_CENTS = 500_000;

    public function authorize(): bool
    {
        return $this->user()?->can('updatePrices', $this->route('room')) ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $montant = function (string $champ, mixed $valeur, Closure $echec): void {
            $cents = is_string($valeur) ? Money::parse($valeur) : null;

            if ($cents === null || $cents === 0) {
                $echec('Écrivez un prix, par exemple 450 ou 450,50.');
            } elseif ($cents > self::MAXIMUM_CENTS) {
                $echec('Ce prix semble trop élevé : '.Money::format(self::MAXIMUM_CENTS).' au maximum.');
            }
        };

        return [
            'prix_seul' => ['bail', 'required', $montant],
            'prix_deux' => ['bail', 'nullable', $montant],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['prix_seul.required' => 'Écrivez le prix pour 1 personne.'];
    }

    public function singleCents(): int
    {
        return (int) Money::parse((string) $this->validated('prix_seul'));
    }

    public function doubleCents(): ?int
    {
        return Money::parse((string) $this->validated('prix_deux'));
    }
}
