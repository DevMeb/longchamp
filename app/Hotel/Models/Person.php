<?php

namespace App\Hotel\Models;

use Database\Factories\Hotel\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Table('hotel_people')]
#[Fillable(['first_name', 'last_name', 'phone', 'email', 'notes'])]
#[UseFactory(PersonFactory::class)]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    /** @return HasMany<Stay, $this> */
    public function stays(): HasMany
    {
        return $this->hasMany(Stay::class);
    }

    /** Nom complet : documents imprimés seulement. */
    public function fullName(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    /** « Brigitte V. » : forme utilisée dans toutes les listes. */
    public function shortName(): string
    {
        return $this->first_name.' '.Str::upper(Str::substr($this->last_name, 0, 1)).'.';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['anonymized_at' => 'datetime'];
    }
}
