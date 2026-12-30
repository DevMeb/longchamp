<?php

namespace App\Hotel\Http\Requests;

use App\Hotel\Actions\IssueExtraInvoice;
use App\Hotel\Services\HotelCalendar;
use App\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** « Facturer une perte ou un dégât ». */
class ExtraInvoiceRequest extends HotelRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'cle' => ['required', 'uuid'],
            'lignes' => ['required', 'array', 'max:20'],
            'lignes.*.code' => ['required', 'string', 'max:30', 'distinct'],
            'lignes.*.quantite' => ['required', 'integer', 'between:1,10'],
            'lignes.*.montant' => ['bail', 'required', $this->montant()],
            'lignes.*.libelle' => ['nullable', 'required_if:lignes.*.code,other', 'string', 'max:100'],
            'remarque' => ['nullable', 'string', 'max:300'],
            // Vide = à payer aujourd'hui
            'date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.HotelCalendar::today()->toDateString(), 'before:'.HotelCalendar::today()->addYear()->toDateString()],
            'photos_sortie' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.IssueExtraInvoice::PHOTOS],
            'photos.*' => ['bail', 'required', ...$this->photo()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'lignes.required' => 'Choisissez au moins une chose à facturer.',
            'lignes.*.montant.required' => 'Écrivez un montant.',
            'lignes.*.libelle.required_if' => 'Dites ce que vous facturez.',
            'date.after_or_equal' => 'Cette date est passée.',
            'date.before' => 'Cette date est trop lointaine.',
            'photos.max' => 'Pas plus de '.IssueExtraInvoice::PHOTOS.' photos.',
            'photos.*.uploaded' => 'Une photo n’est pas arrivée. Réessayez.',
            'photos.*.mimetypes' => 'Prenez des photos (JPEG ou PNG).',
            'photos.*.max' => 'Une photo est trop lourde. Reprenez-la.',
        ];
    }

    /** @return list<array{code: string, quantity: int, unit_cents: int, label: string|null}> */
    public function lines(): array
    {
        return array_values(array_map(fn (array $ligne): array => [
            'code' => (string) $ligne['code'],
            'quantity' => (int) $ligne['quantite'],
            'unit_cents' => (int) Money::parse((string) $ligne['montant']),
            'label' => isset($ligne['libelle']) ? (string) $ligne['libelle'] : null,
        ], (array) $this->validated('lignes')));
    }

    /** @return list<string> */
    public function photoContents(): array
    {
        return array_map(fn (UploadedFile $photo): string => (string) $photo->get(), array_values((array) $this->file('photos', [])));
    }
}
