<?php

namespace App\Hotel\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** Référent d'un organisme. */
#[Table('hotel_contacts')]
#[Fillable(['organization_id', 'name', 'email', 'phone'])]
class Contact extends Model {}
