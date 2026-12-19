<?php

use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\ItemState;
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

/** État des lieux commencé, clés notées : prêt à relire. */
function etatDesLieuxPret(): Inspection
{
    $inspection = app(StartInspection::class)->handle(arriveeDeLea());
    app(UpdateInspection::class)->keys($inspection, 2);

    return $inspection;
}

it('fait l’état des lieux après l’entrée, le fait signer et le retrouve sur la fiche', function (string $appareil) {
    $stay = arriveeDeLea();

    ouvrir("/hotel/entrer/{$stay->id}/termine", $appareil)
        ->press('Faire l\'état des lieux')
        ->click('summary:has-text("Matelas")')
        ->click('details[open] label:has-text("Usé")')
        ->fill('details[open] textarea', 'Tache au milieu')
        ->click('label:has-text("2clés")')
        ->press('Relire et faire signer')
        ->assertSee('À relire ensemble')
        ->assertSee('Tache au milieu')
        ->press('Faire signer')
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
        ->and($inspection->keys_count)->toBe(2)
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
        ->press('Faire signer')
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

it('demande le nombre de clés avant de relire', function (string $appareil) {
    $inspection = app(StartInspection::class)->handle(arriveeDeLea());

    ouvrir("/hotel/etats-des-lieux/{$inspection->id}", $appareil)
        ->press('Relire et faire signer')
        ->assertSee('Choisissez le nombre de clés remises.')
        ->assertNoJavaScriptErrors();
})->with('appareils');
