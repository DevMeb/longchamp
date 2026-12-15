<?php

namespace App\Hotel\Enums;

/** Choix du patron sur l'argent en trop. Sans choix, il est seulement affiché : rien d'automatique. */
enum OverpaymentDecision: string
{
    /** Déduit des prochaines factures, au fur et à mesure. */
    case Keep = 'keep';
    case Refunded = 'refunded';
}
