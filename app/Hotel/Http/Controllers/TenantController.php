<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Models\Stay;
use App\Hotel\Services\TenantDirectory;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantController
{
    public function __construct(private readonly TenantDirectory $directory) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Stay::class);

        return Inertia::render('Hotel/Locataires', [
            'presents' => $this->directory->present()->map($this->directory->rowWithFullName(...))->values(),
            'partis' => $this->directory->gone()->map($this->directory->rowWithFullName(...))->values(),
        ]);
    }

    public function show(Stay $stay): Response
    {
        Gate::authorize('view', $stay);

        return Inertia::render('Hotel/Locataire', ['locataire' => $this->directory->sheet($stay)]);
    }
}
