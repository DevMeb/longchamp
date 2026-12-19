<?php

namespace App\Hotel\Http\Controllers;

use App\Alerts\Models\Alert;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Models\Stay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Chacun ne voit et n'ouvre que ses propres alertes. */
class AlertController
{
    public function index(#[CurrentUser] User $user, GenerateAlerts $generateAlerts): Response
    {
        Gate::authorize('viewAny', Stay::class);
        $generateAlerts->handle();
        $paris = config('site.timezone');
        $aujourdhui = CarbonImmutable::now($paris)->startOfDay();

        return Inertia::render('Hotel/Alertes', [
            'alertes' => Alert::for($user)->where('type', 'like', 'hotel.%')->orderByDesc('created_at')->orderBy('id')->limit(100)->get()
                ->map(function (Alert $alert) use ($aujourdhui, $paris): array {
                    $quand = CarbonImmutable::parse($alert->created_at)->setTimezone($paris);

                    return [
                        'id' => $alert->id,
                        ...$alert->data,
                        'lue' => $alert->read_at !== null,
                        'quand' => $quand->locale('fr')->isoFormat('dddd Do MMMM'),
                        'groupe' => match (true) {
                            $quand->gte($aujourdhui) => 'Aujourd’hui',
                            $quand->gte($aujourdhui->subDays(7)) => 'Cette semaine',
                            default => 'Avant',
                        },
                    ];
                }),
        ]);
    }

    public function open(#[CurrentUser] User $user, string $alert): RedirectResponse
    {
        $alerte = Alert::for($user)->findOrFail($alert);
        $alerte->update(['read_at' => $alerte->read_at ?? now()]);

        return redirect()->to($alerte->data['lien']);
    }

    public function readAll(#[CurrentUser] User $user): RedirectResponse
    {
        Alert::for($user)->unread()->where('type', 'like', 'hotel.%')->update(['read_at' => now()]);

        return redirect()->route('hotel.alertes.index');
    }
}
