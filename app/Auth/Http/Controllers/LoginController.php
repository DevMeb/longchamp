<?php

namespace App\Auth\Http\Controllers;

use App\Auth\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Écran d'arrivée après connexion : config/site.php (le socle ne connaît pas les modules). */
class LoginController
{
    public function create(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to(config('site.accueil'));
        }

        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        return redirect()->intended(config('site.accueil'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Les écrans déjà vus (noms, montants) deviennent illisibles par le bouton « retour »
        Inertia::clearHistory();

        return redirect()->route('login');
    }
}
