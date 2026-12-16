<?php

namespace App\Hotel\Policies;

use App\Models\User;

/**
 * Séjours, factures, paiements, remboursements : un seul droit pour l'instant, celui d'ouvrir l'hôtel. Des
 * droits plus fins (consulter sans encaisser…) se sépareront ici quand l'hôtel aura des employés.
 */
class HotelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hotel.acceder');
    }

    public function view(User $user): bool
    {
        return $user->can('hotel.acceder');
    }

    public function create(User $user): bool
    {
        return $user->can('hotel.acceder');
    }

    public function update(User $user): bool
    {
        return $user->can('hotel.acceder');
    }
}
