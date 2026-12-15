<?php

namespace App\Hotel\Enums;

enum StayStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';
}
