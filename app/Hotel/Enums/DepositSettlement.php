<?php

namespace App\Hotel\Enums;

enum DepositSettlement: string
{
    case Returned = 'returned';
    case KeptForDebt = 'kept_for_debt';
    case PartiallyKept = 'partially_kept';
}
