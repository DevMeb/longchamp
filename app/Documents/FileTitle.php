<?php

namespace App\Documents;

use Illuminate\Support\Str;

/** Nom d'un PDF et titre du partage. Sans accents ni apostrophes, que les en-têtes HTTP et certaines messageries abîment. */
final class FileTitle
{
    /** « FACTURE MARTIN JANVIER 2027 » */
    public static function from(string $texte): string
    {
        return trim((string) preg_replace('/[^A-Z0-9-]+/', ' ', strtoupper(Str::ascii($texte))));
    }
}
