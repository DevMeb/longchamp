<?php

namespace App\Contact\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * Message reçu par le formulaire de contact. Conservé 12 mois (durée annoncée dans la
 * politique de confidentialité), purgé par `model:prune` (routes/console.php).
 */
#[Fillable(['name', 'email', 'phone', 'message'])]
class ContactMessage extends Model
{
    use Prunable;

    public const RETENTION_MONTHS = 12;

    /** @return Builder<ContactMessage> */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
