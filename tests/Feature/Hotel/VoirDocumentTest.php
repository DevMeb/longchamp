<?php

use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\SetGuardian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
});

it('ouvre facture et reçu dans l’application, avec un retour', function () {
    actingAs(User::factory()->patron()->create());
    $stay = entrer();
    $stay->person->update(['last_name' => 'Martin']);
    [$facture, $paiement] = [$stay->invoices()->sole(), $stay->payments()->sole()];

    get("/hotel/factures/{$facture->id}/pdf/voir")->assertInertia(fn (Assert $page) => $page->component('Hotel/VoirDocument')
        ->where('adresse', "/hotel/factures/{$facture->id}/pdf")->where('fichier', 'FACTURE MARTIN JANVIER 2027')->where('retour', "/hotel/factures/{$facture->id}"));
    get("/hotel/paiements/{$paiement->id}/recu/voir")->assertInertia(fn (Assert $page) => $page
        ->where('adresse', "/hotel/paiements/{$paiement->id}/recu")->where('retour', "/hotel/locataires/{$stay->id}"));
    get("/hotel/locataires/{$stay->id}/identite/voir")->assertInertia(fn (Assert $page) => $page
        ->where('adresse', "/hotel/locataires/{$stay->id}/identite")->where('fichier', null));
});

it('refuse l’écran d’un document à qui n’a pas accès à l’hôtel', function () {
    $stay = entrer();
    $adresse = "/hotel/factures/{$stay->invoices()->sole()->id}/pdf/voir";

    get($adresse)->assertRedirect('/login');
    actingAs(User::factory()->create())->get($adresse)->assertForbidden();
});

it('donne les adresses du tuteur avec la facture, sauf si elle est annulée', function () {
    actingAs(User::factory()->patron()->create());
    $stay = entrer();
    $facture = $stay->invoices()->sole();
    $ecrans = ["/hotel/factures/{$facture->id}" => 'facture.tuteur', "/hotel/factures/{$facture->id}/pdf/voir" => 'tuteur'];
    foreach ($ecrans as $adresse => $prop) {
        get($adresse)->assertInertia(fn (Assert $page) => $page->where($prop, null));
    }

    app(SetGuardian::class)->handle($stay, 'UDAF Fictive', null, [['nom' => 'Mme A', 'email' => 'a@udaf.test'], ['nom' => 'M. B', 'email' => 'b@udaf.test']]);
    foreach ($ecrans as $adresse => $prop) {
        get($adresse)->assertInertia(fn (Assert $page) => $page->where($prop, ['nom' => 'UDAF Fictive', 'adresses' => ['a@udaf.test', 'b@udaf.test'], 'sejour' => $stay->id]));
    }

    app(CancelInvoice::class)->handle($facture, 'Essai');
    foreach ($ecrans as $adresse => $prop) {
        get($adresse)->assertInertia(fn (Assert $page) => $page->where($prop, null));
    }
});
