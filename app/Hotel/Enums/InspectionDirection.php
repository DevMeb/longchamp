<?php

namespace App\Hotel\Enums;

/** Sens d'un état des lieux. Celui de sortie se compare à celui d'entrée, élément par élément. */
enum InspectionDirection: string
{
    case Entry = 'entry';
    case Exit = 'exit';
}
