<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\PlanDeparture;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\BillingPeriod;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\ResidenceCertificate;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Demande du 30/12/2026 : attestation de résidence, un mois renouvelable, aux dates de facturation.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

function lucas(): Person
{
    return Person::factory()->create(['first_name' => 'Lucas', 'last_name' => 'Bérard']);
}

function sejourEcrit(Stay $stay): string
{
    return app(ResidenceCertificate::class)->content(Stay::findOrFail($stay->id))['sejour'];
}

function attestationImprimee(Stay $stay, bool $avecLoyer = false): string
{
    $contenu = app(ResidenceCertificate::class)->content(Stay::findOrFail($stay->id));

    return (string) preg_replace('/\s+/u', ' ', strip_tags(view('pdf.attestation', [...$contenu, 'etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null, 'loyer' => $avecLoyer ? $contenu['loyer'] : null, 'date' => '12 janvier 2027', 'signataire' => 'Camille Fictif', 'qualite' => 'gérant'])->render()));
}

it('montre ce qui sera écrit, fait le PDF, l’archive et l’ouvre dans l’application', function () {
    $stay = entrer(person: lucas());
    get("/hotel/locataires/{$stay->id}/attestation")->assertInertia(fn (Assert $page) => $page->component('Hotel/Attestation')
        ->where('contenu.locataire', 'Lucas Bérard')->where('contenu.arrivee', '12 janvier 2027')->where('signataire', true)
        ->where('contenu.sejour', 'Séjour d’un mois renouvelable, période en cours : du 12 janvier au 11 février 2027'));

    $reponse = post("/hotel/locataires/{$stay->id}/attestation", ['loyer' => false]);
    $document = $stay->certificates()->sole();
    $reponse->assertRedirect("/hotel/locataires/{$stay->id}/attestations/{$document->id}/voir");

    get("/hotel/locataires/{$stay->id}/attestations/{$document->id}/voir")->assertInertia(fn (Assert $page) => $page
        ->where('fichier', 'ATTESTATION DE RESIDENCE BERARD 12 JANVIER 2027')->where('retour', "/hotel/locataires/{$stay->id}")->where('tuteur', null));
    $pdf = get("/hotel/locataires/{$stay->id}/attestations/{$document->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toContain('/Count 1')->toContain('Atkinson')
        ->and(ActivityEntry::where('action', 'hotel.attestation.faite')->sole()->toJson())->not->toContain('rard');

    // Une autre, plus tard : l'ancienne reste
    travelTo('2027-02-20 09:00:00 UTC');
    post("/hotel/locataires/{$stay->id}/attestation", ['loyer' => true])->assertRedirect();
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->has('locataire.attestations', 2)->where('locataire.attestations.1.id', $document->id));
});

it('écrit le signataire, la chambre et la ville ; le loyer seulement si le patron le demande', function () {
    $stay = entrer(room: Room::factory()->create(['number' => '4']), person: lucas());

    $texte = attestationImprimee($stay);
    expect($texte)->toContain('Camille Fictif, gérant de Société Fictive')->toContain('1 rue du Test, 75000 Paris')
        ->toContain('atteste que Lucas Bérard réside dans l’établissement, chambre 4, depuis le 12 janvier 2027')->toContain('Fait à Paris, le 12 janvier 2027')
        ->and(str_contains($texte, '450'))->toBeFalse()
        ->and(attestationImprimee($stay, avecLoyer: true))->toContain('Loyer mensuel : 450,00 €');
});

it('suit la période de facturation en cours, même si la facture suivante est déjà faite', function () {
    $stay = entrer();
    nuitDu('2027-02-09');
    expect($stay->invoices()->count())->toBe(2)->and(sejourEcrit($stay))->toContain('du 12 janvier au 11 février 2027');

    nuitDu('2027-02-12');
    expect(sejourEcrit($stay))->toContain('du 12 février au 11 mars 2027');
});

it('calcule la période d’un locataire déjà là, avant sa première facture', function () {
    $stay = app(ResumeStay::class)->handle(Room::factory()->create(), lucas(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::None, 0);

    expect($stay->invoices()->count())->toBe(0)
        ->and(sejourEcrit($stay))->toContain('du 20 décembre 2026 au 19 janvier 2027')
        ->and(app(ResidenceCertificate::class)->content($stay)['arrivee'])->toBe('1er mars 2025');
});

it('trouve la période qui contient un jour, fins de mois comprises', function (string $jour, int $paiement, string $debut, string $fin) {
    $periode = BillingPeriod::containing(jour($jour), $paiement);

    expect([$periode->start->toDateString(), $periode->end->toDateString()])->toBe([$debut, $fin]);
})->with([
    'le jour même' => ['2027-02-06', 6, '2027-02-06', '2027-03-05'],
    'la veille' => ['2027-02-05', 6, '2027-01-06', '2027-02-05'],
    'jour 31, en février' => ['2027-02-10', 31, '2027-01-31', '2027-02-27'],
    'jour 31, dernier jour de février' => ['2027-02-28', 31, '2027-02-28', '2027-03-30'],
    'changement d’année' => ['2026-12-30', 6, '2026-12-06', '2027-01-05'],
]);

it('n’écrit pas « renouvelable » quand le départ est prévu avant la fin de la période', function () {
    $stay = entrer();
    app(PlanDeparture::class)->handle($stay, jour('2027-01-30'));
    expect(sejourEcrit($stay))->toBe('Séjour en cours, du 12 janvier au 30 janvier 2027');
});

it('écrit la nouvelle chambre après un changement', function () {
    $stay = entrer(room: Room::factory()->create(['number' => '4']));
    app(ChangeRoom::class)->handle($stay, Room::factory()->create(['number' => '9']), 45_000);

    expect(app(ResidenceCertificate::class)->content(Stay::findOrFail($stay->id))['chambre'])->toBe('9');
});

it('refuse un locataire parti, ou une attestation sans signataire', function () {
    $stay = entrer();
    Establishment::current()->update(['signatory_name' => null]);
    get("/hotel/locataires/{$stay->id}/attestation")->assertInertia(fn (Assert $page) => $page->where('signataire', false));
    post("/hotel/locataires/{$stay->id}/attestation", ['loyer' => false])->assertSessionHas('error');

    artisan('etablissement:definir', ['--signataire' => true])
        ->expectsQuestion('Prénom et nom de la personne qui signe', 'Camille Fictif')
        ->expectsQuestion('Sa qualité (gérant, gérante, directeur…)', 'Gérante')
        ->expectsOutput('Attestations signées par : Camille Fictif, gérante.')->assertSuccessful();
    expect(Establishment::current()->hasSignatory())->toBeTrue()->and(Establishment::current()->legal_name)->toBe('Société Fictive');

    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);
    post("/hotel/locataires/{$stay->id}/attestation", ['loyer' => false])->assertSessionHas('error');
    expect($stay->certificates()->count())->toBe(0);
});

it('ne sert une attestation qu’avec son locataire, et à qui a accès à l’hôtel', function () {
    [$un, $deux] = [entrer(), entrer()];
    app(SetGuardian::class)->handle($un, 'UDAF Fictive', null, [['nom' => 'Mme A', 'email' => 'a@udaf.test']]);
    post("/hotel/locataires/{$un->id}/attestation", ['loyer' => false]);
    $document = $un->certificates()->sole();
    $facture = $un->invoices()->sole()->documents()->first();

    get("/hotel/locataires/{$un->id}/attestations/{$document->id}/voir")->assertInertia(fn (Assert $page) => $page->where('tuteur.adresses', ['a@udaf.test']));
    get("/hotel/locataires/{$deux->id}/attestations/{$document->id}")->assertNotFound();
    get("/hotel/locataires/{$un->id}/attestations/{$facture?->id}")->assertNotFound();

    actingAs(User::factory()->create());
    foreach (['attestation', "attestations/{$document->id}", "attestations/{$document->id}/voir"] as $chemin) {
        get("/hotel/locataires/{$un->id}/{$chemin}")->assertForbidden();
    }
    post("/hotel/locataires/{$un->id}/attestation", ['loyer' => false])->assertForbidden();
});
