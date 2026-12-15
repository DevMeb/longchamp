<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CreateAllDueInvoices;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\RoomDirectory;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(RoomDirectory $directory, CreateAllDueInvoices $createAllDueInvoices): Response
    {
        $createAllDueInvoices->ifNotDoneToday();

        return Inertia::render('Hotel/Accueil', [
            'aujourdhui' => Str::ucfirst(HotelCalendar::today()->locale('fr')->isoFormat('dddd D MMMM')),
            'zones' => $directory->byZone(),
        ]);
    }
}
