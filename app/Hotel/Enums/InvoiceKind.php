<?php

namespace App\Hotel\Enums;

enum InvoiceKind: string
{
    case Rent = 'rent';
    case Nights = 'nights';
    case Extra = 'extra';
    case OpeningBalance = 'opening_balance';
}
