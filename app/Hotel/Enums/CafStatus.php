<?php

namespace App\Hotel\Enums;

enum CafStatus: string
{
    case None = 'none';
    case PaidToTenant = 'paid_to_tenant';
    case Pending = 'pending';
    case PaidToHotel = 'paid_to_hotel';
}
