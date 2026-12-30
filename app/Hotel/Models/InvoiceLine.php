<?php

namespace App\Hotel\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('hotel_invoice_lines')]
#[Fillable(['invoice_id', 'element', 'label', 'quantity', 'unit_price_cents', 'amount_cents'])]
class InvoiceLine extends Model {}
