<?php

use App\Hotel\Actions\FinishInspection;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\ItemState;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Person;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

// État des lieux d'entrée, du téléphone du patron à la signature du locataire.

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function arriveeDeLea(): Stay
{
    return entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), etatDesLieux: false);
}

/** État des lieux commencé, deux clés notées : prêt à relire. */
function etatDesLieuxPret(): Inspection
{
    $inspection = app(StartInspection::class)->handle(arriveeDeLea());
    app(UpdateInspection::class)->handedOver($inspection, keys: 2);

    return $inspection;
}

it('fait l’état des lieux après l’entrée, le fait signer et le retrouve sur la fiche', function (string $appareil) {
    $stay = arriveeDeLea();

    $page = ouvrir("/hotel/entrer/{$stay->id}/termine", $appareil)
        ->press('Faire l\'état des lieux')
        ->click('summary:has-text("Matelas")')
        ->click('details[open] label:has-text("Usé")')
        ->fill('details[open] textarea', 'Tache au milieu')
        ->click('[aria-label="Clé : un de plus"]')
        ->click('[aria-label="Badge : un de moins"]');
    $page->press('Relire et faire signer')
        ->assertSee('À relire ensemble')
        ->assertSee('Tache au milieu')
        ->assertSee('Remis au locataire : 2 clés, 0 badge')
        ->press('Signer seulement l\'état des lieux')
        ->assertSee('Léa signe ici')
        ->drag('#contenu canvas', 'button:has-text("Terminer")')
        ->press('Terminer')
        ->assertSee('C\'est terminé.')
        ->click('a:has-text("Voir sa fiche")')
        ->assertDontSee('Faire l\'état des lieux')
        ->click('summary:has-text("Ses documents")')
        ->assertSee('État des lieux d\'entrée')
        ->assertNoJavaScriptErrors();

    $inspection = Inspection::sole();
    $matelas = $inspection->items()->where('label', 'Matelas')->sole();
    expect($inspection->mode)->toBe(InspectionMode::Screen)
        ->and([$inspection->keys_count, $inspection->badges_count])->toBe([2, 0])
        ->and([$matelas->state, $matelas->note])->toBe([ItemState::Worn, 'Tache au milieu']);
})->with('appareils');

it('reprend là où le patron s’est arrêté', function (string $appareil) {
    $stay = arriveeDeLea();

    ouvrir("/hotel/locataires/{$stay->id}", $appareil)
        ->press('Faire l\'état des lieux')
        ->click('summary:has-text("Sol")')
        ->click('details[open] label:has-text("Abîmé")')
        ->assertSee('Enregistré à')
        ->navigate('/hotel')
        ->navigate("/hotel/locataires/{$stay->id}")
        ->press('Continuer l\'état des lieux')
        ->assertSeeIn('summary:has-text("Sol")', 'Abîmé')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('ne termine pas sans signature, sauf avec un motif', function (string $appareil) {
    $inspection = etatDesLieuxPret();

    $page = ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)
        ->press('Relire et faire signer')
        ->assertSee('Tout est en bon état.')
        ->press('Signer seulement l\'état des lieux')
        ->press('Terminer')
        ->assertSee('La signature est vide.');
    expect($inspection->refresh()->isClosed())->toBeFalse();

    $page->click('button:has-text("ne veut pas signer")')
        ->fill('motif', 'Parti travailler')
        ->press('Terminer sans signature')
        ->assertSee('n\'a pas signé : Parti travailler')
        ->assertNoJavaScriptErrors();
    expect($inspection->refresh()->mode)->toBe(InspectionMode::Refused);
})->with('appareils');

it('part d’une clé et d’un badge, sans rien toucher', function (string $appareil) {
    $inspection = app(StartInspection::class)->handle(arriveeDeLea());

    ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)
        ->press('Relire et faire signer')
        ->assertSee('Remis au locataire : 1 clé, 1 badge')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('retrouve la saisie avec le bouton retour du téléphone, sans effacer la remarque', function (string $appareil) {
    $stay = arriveeDeLea();
    $inspection = app(StartInspection::class)->handle($stay);

    $page = ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)
        ->click('summary:has-text("Matelas")')
        ->click('details[open] label:has-text("Usé")')
        ->fill('details[open] textarea', 'Tache')
        ->assertSee('Enregistré à')
        ->click('a:has-text("Sa fiche")')
        ->assertSee('Son loyer')
        ->back()
        ->assertSeeIn('summary:has-text("Matelas")', 'Usé')
        ->click('summary:has-text("Matelas")')
        ->click('details[open] label:has-text("Abîmé")')
        ->assertSee('Enregistré à')
        ->assertNoJavaScriptErrors();

    $matelas = $inspection->items()->where('label', 'Matelas')->sole();
    expect([$matelas->state, $matelas->note])->toBe([ItemState::Damaged, 'Tache']);
})->with('appareils');

it('un changement refusé se lit, sans empêcher de relire', function (string $appareil) {
    $inspection = etatDesLieuxPret();
    $page = ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)->assertSee('touchez ce qui');
    // Même refus que le serveur donne pour une photo de trop. « null » : Playwright appellerait la fonction rendue
    $page->script('const vrai = window.fetch; window.fetch = (a, o) => { window.fetch = vrai; return Promise.resolve(new Response(JSON.stringify({ message: "Pas plus de 20 photos." }), { status: 422 })); }; null');

    $page->click('summary:has-text("Sol")')
        ->click('details[open] label:has-text("Usé")')
        ->assertSee('Pas plus de 20 photos.')
        ->press('Relire et faire signer')
        ->assertSee('Tout est en bon état.')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('fait signer une seule fois le contrat, le règlement et l’état des lieux', function (string $appareil) {
    $inspection = etatDesLieuxPret();
    $sejour = $inspection->occupation->stay_id;

    $page = ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)
        ->press('Relire et faire signer')
        ->click('a:has-text("Lire le contrat et signer")')
        ->assertSee('Le règlement intérieur')->assertSee('pour un mois')->assertSee('2 clés, 1 badge');
    $page->press('Signer')->assertSee('La signature est vide.')
        ->drag('#contenu canvas', 'button:has-text("Effacer")')
        ->click('#contenu button:text-is("Signer")')
        ->assertSee('signé le')
        ->assertNoJavaScriptErrors();
    $page->click('a:has-text("Voir le PDF")')->assertSee('Voir en grand')->assertVisible('canvas[aria-label*="page 1 sur"]');

    expect(Contract::sole()->stay_id)->toBe($sejour)->and($inspection->refresh()->isDone())->toBeTrue();
})->with('appareils');

it('fait l’état des lieux de sortie, facture le dégât, et dit que la caution ne suffit pas', function (string $appareil) {
    $stay = arriveeDeLea();
    $entree = app(StartInspection::class)->handle($stay);
    app(FinishInspection::class)->handle($entree, InspectionMode::Refused, $entree->refresh()->fingerprint(), reason: 'Essai');

    $page = ouvrir("/hotel/locataires/{$stay->id}/sortir", $appareil)
        ->press('Faire l\'état des lieux de sortie')
        ->assertSee('Tout est comme à l\'entrée')
        ->click('summary:has-text("Matelas")')->click('details[open] label:has-text("Abîmé")')
        ->click('[aria-label="Badge : un de moins"]');
    $page->press('Relire et faire signer')->assertSee('Rendu : 1 clé sur 1, 0 badge sur 1')
        ->press('Faire signer')->drag('#contenu canvas', 'button:has-text("Terminer")')->press('Terminer')
        ->assertSee('Ce qui a changé');
    $page->click('a:has-text("Facturer ce qui manque ou est abîmé")')
        ->fill('montant-badge', '20')->fill('montant-mattress', '480');
    $page->press('Faire la facture')->assertSee('faite. Envoyez-la')
        ->navigate("/hotel/locataires/{$stay->id}/sortir")->press('Suivant')
        ->click('label:has-text("La garder pour ce qui est dû")')->assertSee('la caution ne suffit pas');
    $page->press('Suivant')->assertSee('Léa partira en devant encore 200');
    $page->click('button[type="submit"]:has-text("Léa sort")')->assertSee('Léa doit encore 200')->assertNoJavaScriptErrors();
})->with('appareils');
