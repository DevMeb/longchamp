<?php

namespace App\Legal\Http\Controllers;

use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class LegalController
{
    public function mentions(): Response
    {
        return Inertia::render('Legal/Mentions', ['company' => config('company')]);
    }

    public function privacy(): Response
    {
        return Inertia::render('Legal/Confidentialite', ['company' => Arr::only(config('company'), ['name', 'address', 'email'])]);
    }
}
