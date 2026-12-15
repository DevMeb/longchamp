<?php

namespace App\Contact\Http\Controllers;

use App\Contact\Actions\SubmitContactMessage;
use App\Contact\Http\Requests\StoreContactMessageRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContactController
{
    public const SUCCESS = 'Merci, votre message a bien été envoyé.';

    public function create(): Response
    {
        return Inertia::render('Contact', [
            // Formulaire pré-rendu (SSR) : envoyé en POST classique s'il est validé avant le JavaScript
            'csrf' => csrf_token(),
        ]);
    }

    public function store(StoreContactMessageRequest $request, SubmitContactMessage $action): RedirectResponse
    {
        // Champ piège invisible : rempli = robot. Même réponse qu'un succès, rien n'est enregistré.
        if (filled($request->input('site_web'))) {
            return redirect()->route('contact.create')->with('success', self::SUCCESS);
        }

        $action->handle($request->validated());

        return redirect()->route('contact.create')->with('success', self::SUCCESS);
    }
}
