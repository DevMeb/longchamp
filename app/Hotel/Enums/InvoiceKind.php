<?php

namespace App\Hotel\Enums;

enum InvoiceKind: string
{
    case Rent = 'rent';
    case Nights = 'nights';
    /** Facture divers : perte ou dégât. Jamais payée par la CAF. */
    case Extra = 'extra';
    case OpeningBalance = 'opening_balance';
}
