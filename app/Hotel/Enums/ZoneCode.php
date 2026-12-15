<?php

namespace App\Hotel\Enums;

/** Les quatre zones de l'hôtel, fixes. Le code sert dans le fichier de saisie des chambres. */
enum ZoneCode: string
{
    case GroundFloor = 'rdc';
    case FirstFloor = '1er';
    case Private = 'prive';
    case SecondFloor = '2e';

    public function label(): string
    {
        return match ($this) {
            self::GroundFloor => 'Rez-de-chaussée',
            self::FirstFloor => '1er étage',
            self::Private => 'Privé',
            self::SecondFloor => '2e étage',
        };
    }

    public function position(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }
}
