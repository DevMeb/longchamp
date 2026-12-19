<?php

namespace App\Hotel\Enums;

use App\Hotel\Models\Room;

/** Ce que l'on regarde dans une chambre, dans l'ordre de l'écran. */
enum InspectionElement: string
{
    case Cleanliness = 'cleanliness';
    case Walls = 'walls';
    case Ceiling = 'ceiling';
    case Floor = 'floor';
    case Door = 'door';
    case Window = 'window';
    case Electricity = 'electricity';
    case Heating = 'heating';
    case SmokeDetector = 'smoke_detector';
    case Bed = 'bed';
    case Mattress = 'mattress';
    case Table = 'table';
    case Cupboard = 'cupboard';
    case Fridge = 'fridge';
    case Bathroom = 'bathroom';
    /** Ligne libre : sa remarque dit de quoi il s'agit. */
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cleanliness => 'Propreté générale',
            self::Walls => 'Murs et peinture',
            self::Ceiling => 'Plafond',
            self::Floor => 'Sol',
            self::Door => 'Porte et serrure',
            self::Window => 'Fenêtre',
            self::Electricity => 'Électricité et éclairage',
            self::Heating => 'Chauffage',
            self::SmokeDetector => 'Détecteur de fumée',
            self::Bed => 'Lit et sommier',
            self::Mattress => 'Matelas',
            self::Table => 'Table et chaise',
            self::Cupboard => 'Placard',
            self::Fridge => 'Réfrigérateur',
            self::Bathroom => 'Lavabo, douche et WC',
            self::Other => 'Autre',
        };
    }

    /** @return list<self> */
    public static function for(Room $room): array
    {
        return array_values(array_filter(self::cases(), fn (self $element): bool => $element !== self::Bathroom || $room->private_wc));
    }
}
