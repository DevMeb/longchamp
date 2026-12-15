<?php

namespace App\Documents\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** PDF émis, archivé sur le disque privé. Jamais réécrit : une correction crée une nouvelle version. */
#[Table('documents')]
#[Fillable(['documentable_type', 'documentable_id', 'type', 'number', 'version', 'path', 'sha256', 'generated_at'])]
class Document extends Model
{
    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Contenu archivé, vérifié : un fichier absent ou modifié est une erreur, jamais un PDF refait en douce. */
    public function contents(): string
    {
        $contenu = Storage::disk('local')->get($this->path);

        if ($contenu === null || ! hash_equals($this->sha256, hash('sha256', $contenu))) {
            throw new RuntimeException("Document {$this->id} absent ou modifié depuis son archivage.");
        }

        return $contenu;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['generated_at' => 'immutable_datetime', 'version' => 'integer'];
    }
}
