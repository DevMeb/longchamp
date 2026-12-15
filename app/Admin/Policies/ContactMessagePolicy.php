<?php

namespace App\Admin\Policies;

use App\Contact\Models\ContactMessage;
use App\Models\User;

/**
 * Pas de rôles : tout compte admin (Mehdi ou le client) gère les messages.
 */
class ContactMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ContactMessage $message): bool
    {
        return true;
    }

    public function delete(User $user, ContactMessage $message): bool
    {
        return true;
    }
}
