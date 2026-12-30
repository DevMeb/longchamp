<?php

use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\IssueInvoice;
use App\Hotel\Actions\ReserveStay;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;

// Plan de tests, section J, n° 48 : parcours du patron de bout en bout.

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
        ->select('jour', '12')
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
        ->assertVisible('a[href="/hotel/factures/'.($facture->id + 1).'/pdf/voir"]')
        ->assertSee('Payée')
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('fait sortir un locataire qui doit de l’argent, garde sa caution, puis se ravise', function (string $appareil) {
    travelTo(now()->subDays(40));
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    travelBack();
    $chambre = $stay->currentOccupation?->room->number;

    ouvrir('/hotel', $appareil)
        ->assertSee('nouvelle')
        ->click('a[href="/hotel/alertes"]')
        ->assertSee('n’a pas payé')
        ->click('button:has-text("Encaisser")')
        ->assertSee('Enregistrer')
        ->navigate("/hotel/locataires/{$stay->id}")
        ->click('summary:has-text("Modifier")')
        ->click('a:has-text("Faire sortir")')
        ->assertSee('Léa part quand ?')
        ->press('Suivant')
        ->assertSee('Léa doit encore')
        ->press('Suivant')
        ->assertSee('Choisissez ce que devient la caution.')
        ->click('label:has-text("La garder pour ce qui est dû")')
        ->press('Suivant')
        ->assertSee("Léa sort de la chambre {$chambre} ?")
        ->assertSee('gardés pour la dette')
        ->click('button[type="submit"]:has-text("Léa sort")')
        ->assertSee('Sortie enregistrée')
        ->click('button:has-text("Je me suis trompé")')
        ->assertSee('Sortie annulée')
        ->assertNoJavaScriptErrors();

    expect($stay->refresh()->status)->toBe(StayStatus::Active)->and($stay->deposit?->settlement)->toBeNull();
})->with('appareils');

it('règle plus tard, depuis la fiche, une caution gardée en partie', function (string $appareil) {
    $stay = entrer(etatDesLieux: false);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);

    ouvrir('/hotel/alertes', $appareil)
        ->click('button:has-text("Voir la fiche")')
        ->click('label:has-text("En garder une partie")')
        ->fill('gardee', '50')
        ->fill('motif', 'Porte abîmée')
        ->click('label:has-text("Virement")')
        ->press('Régler la caution')
        ->assertSee('Caution réglée.')
        ->assertNoJavaScriptErrors();

    expect($stay->deposit()->sole()->only(['kept_cents', 'returned_cents', 'kept_reason']))->toBe(['kept_cents' => 5_000, 'returned_cents' => 25_000, 'kept_reason' => 'Porte abîmée']);
})->with('appareils');

it('réserve une chambre, reçoit l’argent, puis fait entrer', function (string $appareil) {
    Room::factory()->create(['number' => '3', 'price_single_cents' => 42_000]);
    $aujourdhui = HotelCalendar::today()->toDateString();

    $page = ouvrir('/hotel', $appareil)
        ->click('a:has-text("Réserver")')
        ->click('label:has-text("Chambre 3")')->press('Suivant')
        ->fill('prenom', 'Léa')->fill('nom', 'Martin')->press('Suivant')
        ->press('Suivant')
        ->assertSee('Léa arrive quand ?')->assertDontSee('Déjà là')
        ->press('Suivant')->assertSee('Choisissez une date.')
        ->fill('date', $aujourdhui)->press('Suivant')
        ->press('Suivant')
        ->assertSee('Tout est bon ?')->assertSee('deux documents à envoyer');
    $page->press('Réserver la chambre')->assertSee('Chambre réservée')->assertSee('La caution n’est pas reçue.');
    $page->press('Caution reçue')->assertSee('Caution reçue : la demande est soldée.')
        ->click('a:has-text("Loyer reçu")')->assertValue('montant', '420')->press('Enregistrer')->assertSee('C\'est noté !')
        ->click('a:has-text("Voir sa fiche")')->assertSee('Léa est là ?');
    $page->click('button:has-text("Faire entrer")')->assertSee('Bienvenue Léa !')->assertSee('840')->assertNoJavaScriptErrors();

    expect(Stay::sole()->status)->toBe(StayStatus::Active);
})->with('appareils');

it('annule une réservation déjà payée et dit ce qu’il faut rendre', function (string $appareil) {
    $stay = app(ReserveStay::class)->handle(Room::factory()->create(['number' => '3']), Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), 1, 42_000, HotelCalendar::today()->addDays(4), CafStatus::None, 42_000);
    payer($stay, 42_000);

    $page = ouvrir("/hotel/locataires/{$stay->id}", $appareil)
        ->press('Annuler la réservation')->assertSee('Rendez 420')
        ->click('label:has-text("Virement")');
    $page->click('button:has-text("Oui, annuler")')->assertSee('la chambre est libre')->assertNoJavaScriptErrors();

    expect($stay->refresh()->status)->toBe(StayStatus::Cancelled);
})->with('appareils');

it('encaisse la facture que le locataire dit payer', function (string $appareil) {
    travelTo(now()->subDays(35));
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));
    travelBack();
    $stay->invoices()->sole()->update(['cancelled_at' => now(), 'cancel_reason' => 'Essai']);
    foreach ([2, 1] as $mois) {
        $debut = HotelCalendar::today()->subMonthsNoOverflow($mois);
        app(IssueInvoice::class)->handle($stay, InvoiceKind::Rent, $debut->addDay(), $debut->addMonthNoOverflow(), [['label' => 'Loyer', 'amount_cents' => 45_000]]);
    }
    [$ancienne, $recente] = $stay->invoices()->valid()->get()->all();

    $page = ouvrir("/hotel/factures/{$recente->id}", $appareil)->click('a:has-text("Encaisser")')
        ->assertSee('Pour quelle facture ?')->assertValue('montant', '450')->assertSee('restera à payer');
    $page->press('Enregistrer')->assertSee('C\'est noté !')->assertNoJavaScriptErrors();

    expect([$ancienne->refresh()->remaining(), $recente->refresh()->remaining()])->toBe([45_000, 0]);
})->with('appareils');

it('facture une clé perdue et un matelas, puis encaisse', function (string $appareil) {
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']));

    $page = ouvrir("/hotel/locataires/{$stay->id}", $appareil)
        ->click('summary:has-text("Ses factures")')->click('a:has-text("Facturer une perte ou un dégât")')
        ->click('input[name="cle"]')->fill('montant-cle', '15')
        ->click('input[name="mattress"]')->fill('montant-mattress', '120')
        ->fill('remarque', 'Matelas brûlé')
        ->attach('photo', base_path('public/icones/icone-512.png'))
        ->assertVisible('img[alt="Photo 1"]')->assertSee('135');
    $page->press('Faire la facture')->assertSee('faite. Envoyez-la')->assertSee('Remise en état : Matelas');
    $page->click('a:has-text("Voir le PDF")')->assertSee('Voir en grand')->assertVisible('canvas[aria-label*="page 2 sur 2"]');
    $page->assertNoJavaScriptErrors();
})->with('appareils');
