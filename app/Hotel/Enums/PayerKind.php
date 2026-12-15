<?php

namespace App\Hotel\Enums;

enum PayerKind: string
{
    case Tenant = 'tenant';
    case Caf = 'caf';
    case Organization = 'organization';
    case Deposit = 'deposit';

    /** Reprise : payé d'avance avant l'application. */
    case OpeningAdvance = 'opening_advance';
}
