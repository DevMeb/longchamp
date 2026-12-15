<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'site' => [
                'name' => config('site.name'),
                'description' => config('site.description'),
                'credit' => config('site.credit'),
            ],
            // Le pied de page n'affiche que l'e-mail et le téléphone : le reste (adresse, SIRET, RCS,
            // TVA, capital, hébergeur) n'est transmis que par les pages légales.
            'company' => ['email' => config('company.email'), 'phone' => config('company.phone')],
            'analytics' => [
                'enabled' => filled(config('analytics.script_url')) && filled(config('analytics.site_id')),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
