<?php

namespace App\Alerts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Alerte affichée à une personne. Table `notifications` de Laravel : les notifications push du lot 2
 * pourront s'y brancher.
 *
 * @property array{titre: string, detail: string, lien: string, action: string} $data
 */
#[Table('notifications')]
#[Fillable(['type', 'notifiable_type', 'notifiable_id', 'key', 'data', 'read_at'])]
class Alert extends Model
{
    use HasUuids;

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function for(Builder $query, User $user): void
    {
        $query->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id);
    }

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function unread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
