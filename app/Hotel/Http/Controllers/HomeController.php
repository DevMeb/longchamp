<?php

namespace App\Hotel\Http\Controllers;

use App\Alerts\Models\Alert;
use App\Hotel\Actions\CreateAllDueInvoices;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\RoomDirectory;
use App\Hotel\Services\TenantDirectory;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(RoomDirectory $directory, TenantDirectory $tenants, CreateAllDueInvoices $createAllDueInvoices, GenerateAlerts $generateAlerts, #[CurrentUser] User $user): Response
    {
        $createAllDueInvoices->ifNotDoneToday();
        $generateAlerts->handle();

        return Inertia::render('Hotel/Accueil', [
            'aujourdhui' => Str::ucfirst(HotelCalendar::today()->locale('fr')->isoFormat('dddd Do MMMM')),
            'zones' => $directory->byZone(),
            'en_retard' => $tenants->owing(),
            'alertes' => Alert::for($user)->unread()->where('type', 'like', 'hotel.%')->count(),
            'a_venir' => $tenants->dueThisWeek(),
        ]);
    }
}
