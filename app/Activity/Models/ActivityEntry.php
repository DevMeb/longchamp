<?php

namespace App\Activity\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Une ligne du journal d'activité : écrite une fois, jamais modifiée.
 *
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 */
#[Table('activity_log')]
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'before', 'after'])]
class ActivityEntry extends Model
{
    public const UPDATED_AT = null;

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
