<?php

namespace App\Money;

/**
 * Montants : toujours des centimes entiers en base et dans les calculs, jamais de nombre à virgule.
 */
final class Money
{
    /**
     * Lit un montant tapé au clavier : « 450 », « 450,5 », « 1 250,00 € ». Null s'il est illisible.
     * Le point et la virgule sont des décimales : « 1.250 » (trois décimales) est refusé, pas deviné.
     */
    public static function parse(string $texte): ?int
    {
        $propre = preg_replace('/[\s\x{00A0}\x{202F}€]/u', '', $texte);

        if ($propre === null || preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/', $propre, $parties) !== 1) {
            return null;
        }

        return (int) $parties[1] * 100 + (int) str_pad($parties[2] ?? '', 2, '0');
    }

    /** « 450 € », « 450,50 € », « 1 250 € ». */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', "\u{202F}")."\u{00A0}€";
    }
}
