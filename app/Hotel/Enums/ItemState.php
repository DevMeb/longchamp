<?php

namespace App\Hotel\Enums;

enum ItemState: string
{
    case Good = 'good';
    case Worn = 'worn';
    case Damaged = 'damaged';
    case Replace = 'replace';
    case Broken = 'broken';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bon',
            self::Worn => 'Usé',
            self::Damaged => 'Abîmé',
            self::Replace => 'À changer',
            self::Broken => 'En panne',
        };
    }

    /** Du meilleur au pire, pour comparer la sortie à l'entrée. */
    public function severity(): int
    {
        return match ($this) {
            self::Good => 0,
            self::Worn => 1,
            self::Damaged, self::Broken => 2,
            self::Replace => 3,
        };
    }

    /** L'usure se constate, mais ne se facture pas : proposée à la facture seulement au-delà. */
    public function isDamage(): bool
    {
        return $this->severity() >= 2;
    }
}
