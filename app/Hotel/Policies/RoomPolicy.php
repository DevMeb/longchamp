<?php

namespace App\Hotel\Policies;

use App\Hotel\Models\Room;
use App\Models\User;

class RoomPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hotel.acceder');
    }

    public function view(User $user, Room $room): bool
    {
        return $user->can('hotel.acceder');
    }

    /** Prix proposé seulement : le reste d'une chambre ne se modifie pas dans l'application. */
    public function updatePrices(User $user, Room $room): bool
    {
        return $user->can('hotel.acceder');
    }
}
