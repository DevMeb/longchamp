<?php

use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\ReserveStay;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Database\Seeders\HotelDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\seed;
use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;

// Plan de tests, section J, n° 46 : aucun défilement horizontal sur un téléphone.
// 375 px : largeur la plus étroite demandée par la spec (§ UX / UI de la V1).
// Chaque nouvel écran s'ajoute à la liste.

uses(RefreshDatabase::class);

it('tient dans la largeur d’un téléphone, sans défilement horizontal', function (string $adresse, bool $connecte, int $largeur) {
    seed(HotelDemoSeeder::class);
    // Nom long, retard et versement CAF : les lignes les plus chargées
    travelTo(now()->subDays(40));
    $stay = entrer(123_456, room: Room::firstWhere('number', '10'), caf: CafStatus::PaidToHotel, person: Person::factory()->create(['first_name' => 'Marie-Antoinette', 'last_name' => 'Delagrandmaison-Dupont']));
    app(SetGuardian::class)->handle($stay, 'Union départementale des associations familiales', null, [['nom' => 'Mandataire', 'email' => 'marie-antoinette.delagrandmaison@association-tutelaire-fictive.test']]);
    travelBack();
    artisan('hotel:factures');
    payer($stay, 12_345, PayerKind::Caf);
    if (str_contains($adresse, 'termine') && str_contains($adresse, 'sortir')) {
        app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);
    }
    $reservation = app(ReserveStay::class)->handle(Room::factory()->create(), Person::factory()->create(['first_name' => 'Marie-Antoinette', 'last_name' => 'Delagrandmaison-Dupont']), 1, 123_456, HotelCalendar::today()->addDays(3), CafStatus::None, 123_456);
    $adresse = str_replace('{reservation}', (string) $reservation->id, $adresse);
    $adresse = str_replace('{etat_des_lieux}', (string) Inspection::sole()->id, $adresse);
    $adresse = str_replace('{derniere}', (string) $stay->invoices()->reorder('id', 'desc')->firstOrFail()->id, $adresse);
    $adresse = str_replace(['{stay}', '{facture}', '{paiement}'], [(string) $stay->id, (string) $stay->invoices()->firstOrFail()->id, (string) $stay->payments()->firstOrFail()->id], $adresse);
    if ($connecte) {
        actingAs(User::factory()->patron()->create());
    }

    $page = visit($adresse)->resize($largeur, 844)->waitForEvent('networkidle');
    // Étages dépliés : c'est là que les lignes sont les plus larges
    $page->script('document.querySelectorAll("button[aria-expanded]").forEach((b) => b.click()); document.querySelectorAll("details").forEach((d) => { d.removeAttribute("name"); d.open = true; })');

    expect($page->script('document.documentElement.scrollWidth'))->toBeLessThanOrEqual($largeur);
})->with([
    'connexion' => ['/login', false],
    'accueil' => ['/hotel', true],
    'factures' => ['/hotel/factures', true],
    'locataires' => ['/hotel/locataires', true],
    'chambres' => ['/hotel/chambres', true],
    'une chambre' => ['/hotel/chambres/13', true],
    'prix proposé' => ['/hotel/chambres/13/prix', true],
    'entrer' => ['/hotel/entrer', true],
    'entrer terminé' => ['/hotel/entrer/{stay}/termine', true],
    'réserver' => ['/hotel/reserver', true],
    'une réservation' => ['/hotel/locataires/{reservation}', true],
    'encaisser' => ['/hotel/encaisser', true],
    'encaisser, locataire choisi' => ['/hotel/encaisser?locataire={stay}', true],
    'encaisser une facture précise' => ['/hotel/encaisser?locataire={stay}&facture={derniere}', true],
    'versement CAF' => ['/hotel/caf?locataire={stay}', true],
    'paiement noté' => ['/hotel/paiements/{paiement}', true],
    'une facture' => ['/hotel/factures/{facture}', true],
    'voir un PDF' => ['/hotel/factures/{facture}/pdf/voir', true],
    'un locataire' => ['/hotel/locataires/{stay}', true],
    'changer loyer' => ['/hotel/locataires/{stay}/loyer', true],
    'changer chambre' => ['/hotel/locataires/{stay}/chambre', true],
    'corriger une erreur' => ['/hotel/locataires/{stay}/corriger', true],
    'tuteur' => ['/hotel/locataires/{stay}/tuteur', true],
    'situation CAF' => ['/hotel/locataires/{stay}/caf', true],
    'facture divers' => ['/hotel/locataires/{stay}/facture-divers', true],
    'contrat' => ['/hotel/locataires/{stay}/contrat', true],
    'attestation de résidence' => ['/hotel/locataires/{stay}/attestation', true],
    'état des lieux terminé' => ['/hotel/etats-des-lieux/{etat_des_lieux}', true],
    'sortir' => ['/hotel/locataires/{stay}/sortir', true],
    'sortie faite' => ['/hotel/locataires/{stay}/sortir/termine', true],
    'alertes' => ['/hotel/alertes', true],
    'page introuvable' => ['/nulle-part', false],
])->with([375, 390]);

// Étapes des formulaires, avec un texte normal puis agrandi de 25 % (réglage courant sur un téléphone) :
// les boutons du bas débordaient à la dernière étape, que la liste ci-dessus ne voit pas.
it('tient dans la largeur à chaque étape, même avec un texte agrandi', function (int $largeur, int $texte) {
    etablissementFictif();
    Room::factory()->create(['number' => '10']);
    $stay = entrer();
    actingAs(User::factory()->patron()->create());
    $verifier = function ($page) use ($largeur, $texte): void {
        $page->script("document.documentElement.style.fontSize = '{$texte}%'");
        expect($page->script('document.documentElement.scrollWidth'))->toBeLessThanOrEqual($largeur);
    };

    $page = visit('/hotel/entrer?chambre=10')->resize($largeur, 844)->waitForEvent('networkidle');
    $page->fill('prenom', 'Maximilien')->fill('nom', 'Delagrandmaison')->press('Suivant')->assertSee('étape 3');
    $verifier($page);
    $page->press('Suivant')->assertSee('étape 4')->click('label:has-text("Déjà là")')->select('jour', '20')->assertSee('Prochaine facture');
    $verifier($page);
    $page->press('Suivant')->assertSee('étape 5')->click('label:has-text("La CAF paie")')->press('Suivant')->assertSee('étape 6')->click('label:has-text("doit de l")');
    $verifier($page);

    $page = visit("/hotel/locataires/{$stay->id}/sortir")->resize($largeur, 844)->waitForEvent('networkidle');
    $page->press('Suivant')->assertSee('étape 2')->click('label:has-text("En garder une partie")');
    $verifier($page);
    $page->fill('gardee', '50')->fill('motif', 'Porte')->press('Suivant')->assertSee('étape 3');
    $verifier($page);

    $inspection = app(StartInspection::class)->handle(entrer(person: Person::factory()->create(['first_name' => 'Marie-Antoinette']), etatDesLieux: false));
    $page = visit("/hotel/etats-des-lieux/{$inspection->id}")->resize($largeur, 844)->waitForEvent('networkidle');
    $page->click('summary:has-text("Électricité")')->click('details[open] label:has-text("À changer")')->fill('details[open] textarea', 'Interrupteurdelasalledebainarrachédumur')->click('[aria-label="Clé : un de plus"]');
    $verifier($page);
    $page->press('Relire et faire signer')->assertSee('À relire ensemble');
    $verifier($page);
    $page->press('Signer seulement l\'état des lieux')->assertSee('signe ici');
    $verifier($page);
})->with([320, 375, 393])->with([100, 125]);
