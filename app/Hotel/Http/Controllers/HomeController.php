<?php

namespace App\Hotel\Http\Controllers;

use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(): Response
    {
        return Inertia::render('Hotel/Accueil', [
            'aujourdhui' => Str::ucfirst(now(config('site.timezone'))->locale('fr')->isoFormat('dddd D MMMM')),
        ]);
    }
}
