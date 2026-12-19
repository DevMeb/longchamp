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
}
