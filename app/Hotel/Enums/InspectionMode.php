<?php

namespace App\Hotel\Enums;

/** Comment l'état des lieux a été terminé. */
enum InspectionMode: string
{
    case Screen = 'screen';
    case Paper = 'paper';
    /** Le locataire n'a pas voulu ou pas pu signer. */
    case Refused = 'refused';
}
