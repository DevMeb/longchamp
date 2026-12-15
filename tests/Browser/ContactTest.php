<?php

use App\Contact\Mail\NewContactMessageMail;
use App\Contact\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

// Parcours navigateur : le formulaire de contact s'envoie vraiment (JavaScript compris).

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    config(['company.email' => 'contact@entreprise.test']);
});

it('envoie un message valide et confirme l’envoi', function (string $appareil) {
    ouvrir('/contact', $appareil)
        ->fill('name', 'Jeanne Test')
        ->fill('email', 'jeanne@example.com')
        ->fill('message', 'Bonjour, je souhaite un devis.')
        ->press('Envoyer le message')
        ->assertSee('Merci, votre message a bien été envoyé.')
        ->assertNoJavaScriptErrors();

    expect(ContactMessage::where('email', 'jeanne@example.com')->count())->toBe(1);
    Mail::assertQueued(NewContactMessageMail::class);
})->with('appareils');

it('affiche les erreurs en français et n’enregistre rien si le formulaire est vide', function (string $appareil) {
    // Les champs `required` bloqueraient l'envoi dans le navigateur : on les retire pour tester la
    // validation du serveur (celle qui protège réellement).
    $page = ouvrir('/contact', $appareil);
    $page->script('document.querySelectorAll("[required]").forEach((e) => e.removeAttribute("required"))');
    $page->press('Envoyer le message')
        ->assertSee('Le champ nom est obligatoire.')
        ->assertSee('Le champ message est obligatoire.')
        ->assertPathIs('/contact');

    expect(ContactMessage::count())->toBe(0);
    Mail::assertNothingQueued();
})->with('appareils');
