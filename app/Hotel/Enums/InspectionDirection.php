<?php

namespace App\Hotel\Enums;

/** Sens d'un état des lieux. La sortie arrive avec la facture de dégradations. */
enum InspectionDirection: string
{
    case Entry = 'entry';
}
