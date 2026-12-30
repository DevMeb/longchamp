<?php

use App\Hotel\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

// Retour du patron du 29/12/2026 : bloqué dans le PDF, sans retour, dans l'application installée.

uses(RefreshDatabase::class);

it('affiche le PDF dans l’application, l’agrandit, puis revient à la facture, deux fois de suite', function (string $appareil) {
    Storage::fake('local');
    etablissementFictif();
    $facture = entrer()->invoices()->sole();
    actingAs(User::factory()->patron()->create());

    $page = ouvrir("/hotel/factures/{$facture->id}", $appareil);
    foreach ([1, 2] as $fois) {
        $page->click('Voir le PDF')->assertPathIs("/hotel/factures/{$facture->id}/pdf/voir")->assertSee('Voir en grand')->assertVisible('canvas[role="img"]');
        // Une page vraiment dessinée : ni blanche, ni vide
        expect($page->script('(() => { const c = document.querySelector("canvas"); const d = c.getContext("2d").getImageData(0, 0, c.width, c.height).data; let n = 0; for (let i = 0; i < d.length; i += 4) { if (d[i] < 100) n++; } return n > 5000; })()'))->toBeTrue();
        $page->click('Voir en grand')->assertSee('Réduire')->click('Retour')->assertPathIs("/hotel/factures/{$facture->id}")->assertSee('Voir le PDF');
    }
    $page->assertNoJavaScriptErrors();
})->with('appareils');

it('propose de réessayer quand le PDF n’arrive pas', function () {
    Storage::fake('local');
    etablissementFictif();
    $facture = entrer()->invoices()->sole();
    Storage::disk('local')->put($facture->documents()->sole()->path, 'abîmé');
    actingAs(User::factory()->patron()->create());

    ouvrir("/hotel/factures/{$facture->id}/pdf/voir", 'mobile')->assertSee('ne s\'affiche pas')->assertSee('Réessayer')->assertSee('Retour');
});

it('fait une attestation de résidence, l’affiche, puis revient à la fiche où elle est rangée', function (string $appareil) {
    Storage::fake('local');
    etablissementFictif();
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    actingAs(User::factory()->patron()->create());

    $page = ouvrir("/hotel/locataires/{$stay->id}", $appareil)
        ->click('summary:has-text("Ses documents")')
        ->click('a:has-text("Faire une attestation de résidence")')
        ->assertSee('un mois renouvelable')
        ->click('label:has-text("Écrire aussi son loyer")');
    $page->press('Faire l\'attestation')->assertSee('Voir en grand')->assertVisible('canvas[role="img"]');
    $page->click('Retour')->assertPathIs("/hotel/locataires/{$stay->id}")
        ->click('summary:has-text("Ses documents")')->assertSee('Nouvelle attestation de résidence')->assertNoJavaScriptErrors();
    expect($stay->certificates()->count())->toBe(1);
})->with('appareils');

it('ouvre le dépôt de garantie juste après l’entrée, depuis la fiche et depuis les factures', function (string $appareil) {
    Storage::fake('local');
    etablissementFictif();
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    actingAs(User::factory()->patron()->create());

    $page = ouvrir("/hotel/entrer/{$stay->id}/termine", $appareil);
    $page->click('a:has-text("Dépôt de garantie, soldé")')->assertSee('Voir en grand')->assertVisible('canvas[role="img"]');
    $page->click('Retour')->assertSee('Bienvenue Léa')
        ->navigate("/hotel/locataires/{$stay->id}")->click('summary:has-text("Ses factures")')->assertSee('DG-');
    $page->navigate('/hotel/factures')->click('button[aria-pressed="false"]:has-text("Payées")')->assertSee('Dépôts de garantie (cautions)');
    $page->click('a:has-text("DG-")')->assertSee('Voir en grand')->assertNoJavaScriptErrors();
})->with('appareils');
