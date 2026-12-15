<?php

namespace App\Money;

/**
 * Montants : toujours des centimes entiers en base et dans les calculs, jamais de nombre à virgule.
 */
final class Money
{
    /**
     * Lit un montant tapé au clavier : « 450 », « 450,5 », « 1 250,00 € ». Null s'il est illisible :
     * « 12€50 », « 4 50 » ou « 1.250 » sont refusés, jamais devinés. L'espace ne sépare que les milliers,
     * « € » ne se met qu'à la fin, le point et la virgule sont des décimales.
     */
    public static function parse(string $texte): ?int
    {
        $espace = '[ \x{00A0}\x{202F}]';

        if (preg_match("/^\\s*(\\d{1,7}|\\d{1,3}(?:{$espace}\\d{3}){1,2})(?:[.,](\\d{1,2}))?{$espace}*€?\\s*$/u", $texte, $parties) !== 1) {
            return null;
        }

        return (int) preg_replace('/\D/u', '', $parties[1]) * 100 + (int) str_pad($parties[2] ?? '', 2, '0');
    }

    /** « 450,00 € » : documents imprimés. */
    public static function formatFull(int $cents): string
    {
        return number_format($cents / 100, 2, ',', "\u{00A0}")."\u{00A0}€";
    }

    /** « 450 € », « 450,50 € », « 1 250 € ». */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', "\u{202F}")."\u{00A0}€";
    }
}
