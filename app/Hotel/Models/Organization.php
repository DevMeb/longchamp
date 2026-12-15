<?php

namespace App\Hotel\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Organisme : tuteur (`guardian`), ou payeur de nuitées au lot 2 (`payer`). */
#[Table('hotel_organizations')]
#[Fillable(['kind', 'name', 'email', 'phone', 'address'])]
class Organization extends Model
{
    public const string TUTEUR = 'guardian';

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }
}
