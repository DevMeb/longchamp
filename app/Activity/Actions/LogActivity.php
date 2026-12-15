<?php

namespace App\Activity\Actions;

use App\Activity\Models\ActivityEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Écrit dans le journal : qui a fait quoi, sur quoi, valeurs avant et après. À appeler dans la même
 * transaction que le changement. Sans utilisateur connecté (commande, tâche de nuit) : user_id vide.
 */
class LogActivity
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function handle(string $action, Model $subject, ?array $before = null, ?array $after = null): void
    {
        ActivityEntry::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
        ]);
    }
}
