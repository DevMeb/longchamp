<?php

namespace App\Admin\Http\Controllers;

use App\Contact\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Écran d'exemple de la brique admin : messages reçus par le formulaire de contact.
 */
class ContactMessageController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', ContactMessage::class);

        return Inertia::render('Admin/Messages/Index', [
            'messages' => ContactMessage::query()->latest()->paginate(15, ['id', 'name', 'email', 'created_at']),
        ]);
    }

    public function show(ContactMessage $message): Response
    {
        Gate::authorize('view', $message);

        return Inertia::render('Admin/Messages/Show', ['message' => $message]);
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        Gate::authorize('delete', $message);
        $message->delete();

        return redirect()->route('admin.messages.index')->with('success', 'Message supprimé.');
    }
}
