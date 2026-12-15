<?php

use App\Hotel\Enums\CafStatus;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

// Plan de tests, section J, n° 48 : parcours du patron de bout en bout (la sortie s'ajoute à l'étape 4).

uses(RefreshDatabase::class);

beforeEach(function () {
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

it('fait entrer un locataire question par question, puis encaisse', function (string $appareil) {
    Room::factory()->create(['number' => '3', 'price_single_cents' => 42_000, 'price_double_cents' => 50_000]);

    ouvrir('/hotel', $appareil)
        ->click('button:has-text("1er étage")')
        ->click('a[href="/hotel/entrer?chambre=3"]')
        // La chambre est déjà choisie : on commence par la personne
        ->assertSee('Qui arrive ?')
        ->press('Suivant')
        ->assertSee('Écrivez le prénom et le nom.')
        ->fill('prenom', 'Léa')
        ->fill('nom', 'Martin')
        ->press('Suivant')
        ->assertSee('Combien de personnes ?')
        ->assertValue('input[name="loyer"]', '420')
        ->click('label:has-text("personnes")')
        ->assertValue('input[name="loyer"]', '500')
        ->press('Suivant')
        ->assertSee('Léa arrive quand ?')
        ->assertSee('de chaque mois')
        ->press('Suivant')
        ->assertSee('Et la CAF ?')
        ->press('Suivant')
        ->assertSee('Tout est bon ?')
        ->assertSee('À encaisser')
        ->click('button:has-text("a payé : faire entrer")')
        ->assertSee('Bienvenue Léa !')
        ->assertSee('Imprimer le reçu')
        ->click('a:has-text("Voir sa fiche")')
        ->assertSee('Léa Martin')
        ->assertSee('À jour')
        ->click('a:has-text("Encaisser")')
        ->assertSee('Léa est à jour.')
        ->fill('montant', '50')
        ->assertSee('seront une avance')
        ->press('Enregistrer')
        ->assertSee('C\'est noté !')
        ->click('button:has-text("Je me suis trompé")')
        ->assertSee('Paiement annulé.')
        ->assertNoJavaScriptErrors();

    expect(Stay::sole()->credit())->toBe(0)->and(Stay::sole()->rents->sole()->amount_cents)->toBe(50_000);
})->with('appareils');

it('reprend un locataire déjà là et montre la facture à venir', function (string $appareil) {
    Room::factory()->create(['number' => '3']);

    ouvrir('/hotel/entrer?chambre=3', $appareil)
        ->fill('prenom', 'Paul')
        ->fill('nom', 'Morel')
        ->press('Suivant')
        ->press('Suivant')
        ->click('label:has-text("Déjà là")')
        ->fill('date', '2025-03-01')
        ->fill('jour', '12')
        ->assertSee('Prochaine facture')
        ->press('Suivant')
        ->press('Suivant')
        ->click('label:has-text("doit de l")')
        ->fill('solde_montant', '120')
        ->assertSee('Ne comptez pas le loyer du')
        ->assertSee('Caution déjà reçue')
        ->press('Enregistrer')
        ->assertSee('Paul est dans la chambre 3.')
        ->assertNoJavaScriptErrors();

    expect(Stay::sole()->opening_balance_cents)->toBe(12_000)->and(Stay::sole()->billing_day)->toBe(12);
})->with('appareils');

it('note un versement CAF, choisit le trop-perçu, annule et refait une facture', function (string $appareil) {
    $stay = entrer(caf: CafStatus::PaidToHotel, person: Person::factory()->create(['first_name' => 'Ahmed', 'last_name' => 'Tissot']));
    $facture = $stay->invoices()->sole();

    ouvrir("/hotel/locataires/{$stay->id}", $appareil)
        ->click('a:has-text("La CAF a payé")')
        ->fill('montant', '170')
        ->press('Enregistrer')
        ->assertSee('La CAF a versé')
        ->click('a:has-text("Voir sa fiche")')
        ->assertSee('Que faire de cet argent ?')
        ->press('Déduire des prochains loyers')
        ->assertSee('d\'avance')
        ->click('summary:has-text("Ses factures")')
        ->click("a[href='/hotel/factures/{$facture->id}']")
        ->press('Annuler cette facture')
        ->fill('motif', 'Mauvais bouton')
        ->press('Annuler la facture')
        ->assertSee('Motif : Mauvais bouton')
        ->press('Refaire la facture')
        ->assertSee('Facture refaite')
        // L'écran est resté le même : ses liens doivent suivre la nouvelle facture
        ->assertVisible('a[href="/hotel/factures/'.($facture->id + 1).'/pdf"]')
        ->assertSee('Payée')
        ->assertNoJavaScriptErrors();
})->with('appareils');
