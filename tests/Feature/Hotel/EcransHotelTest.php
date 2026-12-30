<?php

use App\Activity\Models\ActivityEntry;
use App\Documents\Models\Document;
use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Contact;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Organization;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\Standing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\call;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\travelTo;

// Écrans de l'étape 3 : ce que le patron voit et envoie. Les calculs sont dans FacturationTest et PaiementsTest.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

/**
 * @param  array<string, mixed>  $change
 * @return array<string, mixed>
 */
function arrivee(array $change = []): array
{
    Room::where('number', '3')->existsOr(fn () => Room::factory()->create(['number' => '3']));

    return [
        'cle' => fake()->uuid(), 'chambre' => '3', 'prenom' => 'Léa', 'nom' => 'Martin', 'personnes' => 1, 'loyer' => '450,50', 'date' => '2027-01-12',
        'deja_la' => false, 'caf' => 'none', 'caution' => '300', 'comment' => 'cash', ...$change,
    ];
}

it('fait entrer un locataire : séjour, facture, paiement, caution et reçu', function () {
    post('/hotel/entrer', arrivee(['telephone' => '06 00 00 00 00']))->assertSessionHasNoErrors()->assertRedirect();

    $stay = Stay::sole();
    expect($stay->person->fullName())->toBe('Léa Martin')
        ->and($stay->person->phone)->toBe('06 00 00 00 00')
        ->and($stay->balance())->toBe(0)
        ->and($stay->deposit?->amount_cents)->toBe(30_000)
        ->and(Payment::sole()->amount_cents)->toBe(45_050);

    get("/hotel/entrer/{$stay->id}/termine")->assertInertia(fn (Assert $page) => $page
        ->component('Hotel/EntrerTermine')->where('encaisse_cents', 75_050)->where('recu.numero', 'R-2027-0001'));
});

it('reprend un locataire déjà là, sans encaisser', function () {
    post('/hotel/entrer', arrivee(['deja_la' => true, 'date' => '2025-03-01', 'jour' => '20', 'solde' => 'doit', 'solde_montant' => '120', 'caution' => '0', 'comment' => null]))
        ->assertSessionHasNoErrors();

    $stay = Stay::sole();
    expect($stay->balance())->toBe(12_000)
        ->and($stay->billing_starts_on->toDateString())->toBe('2027-01-20')
        ->and($stay->deposit)->toBeNull()
        ->and(Payment::count())->toBe(0);
});

it('reprend un locataire qui a payé d’avance : l’avance règle sa première facture', function () {
    post('/hotel/entrer', arrivee(['deja_la' => true, 'date' => '2025-03-01', 'jour' => '20', 'loyer' => '450', 'solde' => 'avance', 'solde_montant' => '600', 'caution' => '450', 'comment' => null]))
        ->assertSessionHasNoErrors();
    $stay = Stay::sole();
    expect($stay->credit())->toBe(60_000)->and($stay->undecidedCredit())->toBe(0);

    nuitDu('2027-01-15');
    nuitDu('2027-02-15');
    $stay->refresh();
    expect($stay->invoices->map->remaining()->all())->toBe([0, 30_000])->and($stay->credit())->toBe(0);
});

it('n’affiche pas en retard un locataire repris dont la CAF n’a pas encore versé', function () {
    travelTo('2026-12-26 09:00:00 UTC');
    // Doit 280 € : le versement de la CAF pour décembre, attendu vers le 5 janvier
    post('/hotel/entrer', arrivee(['deja_la' => true, 'date' => '2025-03-01', 'jour' => '1', 'loyer' => '450', 'solde' => 'doit', 'solde_montant' => '280', 'caf' => 'paid_to_hotel', 'caf_habituel' => '280', 'solde_caf' => '280', 'caution' => '0', 'comment' => null]))
        ->assertSessionHasNoErrors();
    $stay = Stay::sole();
    $retard = fn (): int => Standing::of($stay->refresh()->load(Standing::RELATIONS))->late;

    nuitDu('2027-01-02');
    expect($retard())->toBe(17_000);
    payer($stay, 17_000);
    expect($retard())->toBe(0);
    travelTo('2027-01-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    expect($retard())->toBe(0)->and($stay->refresh()->balance())->toBe(28_000);
});

it('oublie une adresse de tuteur qui ne sert plus à personne, garde le téléphone partagé', function () {
    [$un, $deux] = [entrer(), entrer()];
    put("/hotel/locataires/{$un->id}/tuteur", ['nom' => 'UDAF Fictive', 'telephone' => '01 00 00 00 00', 'adresses' => [['email' => 'fausse@udaf.test'], ['email' => 'bonne@udaf.test']]]);
    put("/hotel/locataires/{$deux->id}/tuteur", ['nom' => 'UDAF Fictive', 'telephone' => '', 'adresses' => [['email' => 'bonne@udaf.test']]]);
    put("/hotel/locataires/{$un->id}/tuteur", ['nom' => 'UDAF Fictive', 'telephone' => '01 00 00 00 00', 'adresses' => []]);

    expect(Contact::pluck('email')->all())->toBe(['bonne@udaf.test'])
        ->and(Organization::sole()->phone)->toBe('01 00 00 00 00');
});

it('garde le tuteur et ses adresses, partagés entre locataires, sans les écrire au journal', function () {
    [$un, $deux] = [entrer(), entrer()];
    $tuteur = ['nom' => 'UDAF Fictive', 'telephone' => '01 00 00 00 00', 'adresses' => [['nom' => 'Mme Référente', 'email' => 'Referente@udaf.test'], ['nom' => '', 'email' => 'accueil@udaf.test']]];

    put("/hotel/locataires/{$un->id}/tuteur", $tuteur)->assertSessionHasNoErrors();
    put("/hotel/locataires/{$deux->id}/tuteur", [...$tuteur, 'adresses' => [['nom' => 'Mme Référente', 'email' => 'referente@udaf.test']]]);

    expect(Organization::count())->toBe(1)->and(Contact::count())->toBe(2)
        ->and($un->recipients()->count())->toBe(2)->and($deux->recipients()->count())->toBe(1)
        ->and(ActivityEntry::all()->toJson())->not->toContain('udaf')->and(ActivityEntry::all()->toJson())->not->toContain('UDAF');
    get("/hotel/locataires/{$un->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.tuteur.nom', 'UDAF Fictive')->has('locataire.tuteur.adresses', 2));

    put("/hotel/locataires/{$un->id}/tuteur", ['nom' => 'X', 'adresses' => [['email' => 'pas une adresse']]])->assertSessionHasErrors('adresses.0.email');
    put("/hotel/locataires/{$un->id}/tuteur", ['nom' => '', 'adresses' => []])->assertSessionHas('success', 'Tuteur retiré.');
    expect($un->refresh()->guardian)->toBeNull()->and($un->recipients()->count())->toBe(0);
});

it('propose les tuteurs des autres locataires avec leurs adresses, sans ceux qui ne servent plus', function () {
    [$un, $deux] = [entrer(), entrer()];
    $envoyer = fn (string $nom) => put("/hotel/locataires/{$un->id}/tuteur", ['nom' => $nom, 'telephone' => '01 00 00 00 00', 'adresses' => [['nom' => 'Mme A', 'email' => 'a@udaf.test']]])->assertSessionHasNoErrors();
    $envoyer('UDAF Mal Écrite');
    $envoyer('UDAF Fictive');

    get("/hotel/locataires/{$deux->id}/tuteur")->assertInertia(fn (Assert $page) => $page->where('tuteur.nom', '')
        ->where('connus', [['nom' => 'UDAF Fictive', 'telephone' => '01 00 00 00 00', 'adresses' => [['nom' => 'Mme A', 'email' => 'a@udaf.test']]]]));
});

it('reprend la fiche d’un ancien locataire au lieu d’en créer une autre', function () {
    $ancienne = Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']);
    Stay::factory()->for($ancienne)->inRoom(Room::factory()->create(), 45_000, '2025-01-01', '2026-03-31')->create();

    get('/hotel/entrer')->assertInertia(fn (Assert $page) => $page->where('anciens.0', ['id' => $ancienne->id, 'prenom' => 'Léa', 'nom' => 'Martin', 'parti' => 'mars 2026', 'doit_cents' => 0]));
    post('/hotel/entrer', arrivee(['personne_id' => $ancienne->id]))->assertSessionHasNoErrors();

    expect(Person::count())->toBe(1)->and($ancienne->stays()->count())->toBe(2);
});

it('refuse une arrivée incomplète, et n’enregistre rien', function (array $change, string $champ) {
    post('/hotel/entrer', arrivee($change))->assertSessionHasErrors($champ);

    expect(Person::count())->toBe(0)->and(Stay::count())->toBe(0);
})->with([
    'sans nom' => [['nom' => ''], 'nom'],
    'sans caution' => [['caution' => '0'], 'caution'],
    'sans mode de paiement' => [['comment' => null], 'comment'],
    'trois personnes' => [['personnes' => 3], 'personnes'],
    'chambre inconnue' => [['chambre' => '99'], 'chambre'],
    'loyer illisible' => [['loyer' => '45€50'], 'loyer'],
    'reprise sans jour' => [['deja_la' => true, 'solde' => 'a_jour'], 'jour'],
    'reprise sans solde' => [['deja_la' => true, 'jour' => '12'], 'solde'],
    'reprise, dette sans la part de la CAF' => [['deja_la' => true, 'jour' => '12', 'solde' => 'doit', 'solde_montant' => '100', 'caf' => 'paid_to_hotel'], 'solde_caf'],
    'reprise, dette sans montant' => [['deja_la' => true, 'jour' => '12', 'solde' => 'doit'], 'solde_montant'],
]);

it('affiche la règle non respectée et garde la saisie, sans rien enregistrer', function () {
    entrer(room: Room::factory()->create(['number' => '3']));

    post('/hotel/entrer', arrivee())->assertRedirect()->assertSessionHas('error', 'La chambre 3 est déjà occupée.');
    expect(Person::count())->toBe(1)->and(Stay::count())->toBe(1);
});

it('annonce les périodes calculées par le serveur', function () {
    get('/hotel/entrer?date=2027-01-31')->assertInertia(fn (Assert $page) => $page
        ->where('apercu.periodes', ['31 janv. → 27 févr.', '28 févr. → 30 mars', '31 mars → 29 avr.']));
    get('/hotel/entrer?date=2025-03-01&jour=20')->assertInertia(fn (Assert $page) => $page->where('apercu.premiere_le', '20 janv. 2027'));
    get('/hotel/entrer?date=n-importe-quoi')->assertOk();
});

it('encaisse, garde l’avance annoncée, puis annule', function () {
    $stay = entrer();
    nuitDu('2027-02-07');

    post("/hotel/locataires/{$stay->id}/paiements", ['qui' => 'tenant', 'montant' => '500', 'comment' => 'cash', 'cle' => fake()->uuid()])->assertSessionHasNoErrors();
    $paiement = Payment::latest('id')->firstOrFail();

    get("/hotel/paiements/{$paiement->id}")->assertInertia(fn (Assert $page) => $page
        ->where('solde_cents', 0)->where('avance_cents', 5_000)->where('a_decider_cents', 0)->where('paiement.recu', 'R-2027-0002'));

    post("/hotel/paiements/{$paiement->id}/annuler")->assertRedirect("/hotel/locataires/{$stay->id}");
    expect($stay->refresh()->balance())->toBe(45_000);
});

it('enregistre un versement de la CAF et laisse le patron décider du trop-perçu', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-07');

    post("/hotel/locataires/{$stay->id}/paiements", ['qui' => 'caf', 'montant' => '600', 'cle' => fake()->uuid()])->assertSessionHasNoErrors();
    expect(Payment::latest('id')->firstOrFail()->method)->toBe(PaymentMethod::Transfer);
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->where('locataire.a_decider_cents', 15_000));

    post("/hotel/locataires/{$stay->id}/trop-percu", ['choix' => 'refunded', 'cents' => 15_000])->assertSessionHas('success');
    expect($stay->refresh()->credit())->toBe(0);

    post('/hotel/remboursements/'.Refund::sole()->id.'/annuler')->assertSessionHas('success');
    expect($stay->refresh()->undecidedCredit())->toBe(15_000);
});

it('attend la part de la CAF en bleu, puis la compte en retard après le jour de marge', function () {
    $stay = entrer(caf: CafStatus::PaidToHotel);
    nuitDu('2027-02-07');
    payer($stay, 17_000);
    travelTo('2027-03-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    nuitDu('2027-03-07');

    travelTo('2027-03-13 09:00:00 UTC');
    get('/hotel')->assertInertia(fn (Assert $page) => $page
        ->where('en_retard.0.retard_cents', 17_000)
        ->where('zones.0.chambres.0.occupant.caf_cents', 28_000));

    payer($stay, 17_000);
    travelTo('2027-04-10 09:00:00 UTC');
    get('/hotel')->assertInertia(fn (Assert $page) => $page->has('en_retard', 0));

    travelTo('2027-04-11 09:00:00 UTC');
    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('en_retard.0.caf_retard_cents', 28_000)->where('en_retard.0.retard_cents', 0));
});

it('ne réclame rien à un locataire qui paie sa part avant que la CAF verse celle du mois d’avant', function () {
    // Loyer 450 €, CAF 280 €, part du locataire 170 €, payée le 1er ; la CAF verse le 5 du mois suivant
    travelTo('2027-01-01 09:00:00 UTC');
    $stay = entrer(caf: CafStatus::PaidToHotel);
    $situation = function () use ($stay): array {
        $etat = Standing::of($stay->refresh()->load(Standing::RELATIONS));

        return ['locataire' => $etat->fromTenant(), 'retard' => $etat->late, 'caf' => $etat->fromCaf];
    };
    foreach (['2027-02', '2027-03'] as $mois) {
        nuitDu("{$mois}-01");
        payer($stay, 17_000);
        travelTo("{$mois}-05 09:00:00 UTC");
        if ($mois === '2027-03') {
            payer($stay, 28_000, PayerKind::Caf);
        }
    }

    nuitDu('2027-04-01');
    expect($situation())->toBe(['locataire' => 17_000, 'retard' => 0, 'caf' => 56_000]);
    payer($stay, 17_000);
    expect($situation())->toBe(['locataire' => 0, 'retard' => 0, 'caf' => 56_000]);

    nuitDu('2027-04-02');
    expect($situation())->toBe(['locataire' => 0, 'retard' => 0, 'caf' => 56_000]);
    get('/hotel')->assertInertia(fn (Assert $page) => $page->has('en_retard', 0));
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->where('pas_payees.0.etat', 'caf')->where('pas_payees.1.etat', 'caf'));

    travelTo('2027-04-05 09:00:00 UTC');
    payer($stay, 28_000, PayerKind::Caf);
    expect($situation())->toBe(['locataire' => 0, 'retard' => 0, 'caf' => 28_000]);
});

it('montre sur l’accueil les retards des présents et des partis, et les loyers de la semaine', function () {
    $present = entrer(room: Room::factory()->create(['number' => '2']));
    nuitDu('2027-02-07');
    $parti = Stay::factory()->inRoom(Room::factory()->create(), 45_000, '2026-01-01', '2026-12-31')->create();
    DB::table('hotel_invoices')->insert(['number' => '2026-0900', 'stay_id' => $parti->id, 'kind' => 'rent', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'issue_date' => '2026-11-26', 'due_date' => '2026-12-01']);
    Invoice::firstWhere('number', '2026-0900')?->lines()->create(['label' => 'Loyer', 'quantity' => 1, 'unit_price_cents' => 12_000, 'amount_cents' => 12_000]);

    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('a_venir', 1)->has('en_retard', 1)->where('en_retard.0.parti', true));

    travelTo('2027-02-13 09:00:00 UTC');
    get('/hotel')->assertInertia(fn (Assert $page) => $page
        ->where('a_venir', 0)->has('en_retard', 2)->where('en_retard.0.id', $present->id)->where('en_retard.0.retard_cents', 45_000));
});

it('range les factures par mois et garde les vieilles impayées dans le mois en cours', function () {
    $stay = entrer();
    nuitDu('2027-03-07');
    travelTo('2027-03-20 09:00:00 UTC');

    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page
        ->where('mois', 'Mars 2027')->has('pas_payees', 2)->where('pas_payees.0.ancienne', true)->has('payees', 0));
    get('/hotel/factures?mois=2027-01')->assertInertia(fn (Assert $page) => $page->has('pas_payees', 0)->has('payees', 1));
    get('/hotel/factures?mois=2027-99')->assertOk()->assertInertia(fn (Assert $page) => $page->where('mois', 'Mars 2027'));

    app(CancelInvoice::class)->handle($stay->invoices()->reorder('id', 'desc')->firstOrFail(), 'Essai');
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->has('annulees', 1));
});

it('montre fin décembre les loyers du 1er janvier déjà créés', function () {
    travelTo('2026-12-01 09:00:00 UTC');
    entrer();
    nuitDu('2026-12-28');

    get('/hotel')->assertInertia(fn (Assert $page) => $page->where('a_venir', 1));
    get('/hotel/factures')->assertInertia(fn (Assert $page) => $page->where('mois', 'Décembre 2026')->has('pas_payees', 1)->where('pas_payees.0.echeance', '1er janv.'));
});

it('ne crée pas un second séjour quand le même formulaire est renvoyé', function () {
    $envoi = arrivee();
    post('/hotel/entrer', $envoi)->assertSessionHasNoErrors();
    Room::factory()->create(['number' => '4']);

    post('/hotel/entrer', [...$envoi, 'chambre' => '4'])->assertRedirect('/hotel/entrer/'.Stay::sole()->id.'/termine');
    expect(Person::count())->toBe(1)->and(Payment::count())->toBe(1);
});

it('accepte le dernier versement de la CAF pour un locataire parti', function () {
    $stay = Stay::factory()->inRoom(Room::factory()->create(), 45_000, '2026-01-01', '2026-12-31')->create();

    get("/hotel/caf?locataire={$stay->id}")->assertInertia(fn (Assert $page) => $page->has('locataires', 1)->where('locataires.0.id', $stay->id));
});

it('refuse une photo trop grande pour la mémoire du serveur, sans rien enregistrer', function () {
    // Petit fichier qui annonce 12000 × 12000 points (« bombe » d'image) : refusé sans être ouvert
    $ihdr = 'IHDR'.pack('NNC5', 12_000, 12_000, 8, 2, 0, 0, 0);
    $entetePng = "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr));
    post('/hotel/entrer', arrivee(['identite' => UploadedFile::fake()->createWithContent('cni.png', $entetePng)]))->assertSessionHasErrors('identite');

    expect(Stay::count())->toBe(0)->and(Storage::disk('local')->allFiles('identites'))->toBe([]);
});

it('corrige, annule et refait une facture depuis son écran', function () {
    $stay = entrer();
    nuitDu('2027-02-07');
    $facture = $stay->invoices()->reorder('id', 'desc')->firstOrFail();

    put("/hotel/factures/{$facture->id}", ['montant' => '400'])->assertSessionHas('success');
    expect($stay->refresh()->balance())->toBe(40_000);

    post("/hotel/factures/{$facture->id}/annuler", ['motif' => ''])->assertSessionHasErrors('motif');
    post("/hotel/factures/{$facture->id}/annuler", ['motif' => 'Mauvais bouton'])->assertSessionHas('success');
    get("/hotel/factures/{$facture->id}")->assertInertia(fn (Assert $page) => $page->where('facture.etat', 'annulee')->where('facture.motif', 'Mauvais bouton'));

    post("/hotel/factures/{$facture->id}/refaire")->assertSessionHas('success', 'Facture refaite : 2027-0003.');
    expect($stay->refresh()->balance())->toBe(40_000);
});

it('change loyer, chambre et situation CAF depuis la fiche', function () {
    $stay = entrer();
    Room::factory()->create(['number' => '7']);

    put("/hotel/locataires/{$stay->id}/loyer", ['loyer' => '500', 'personnes' => 2, 'date' => ''])->assertSessionHas('success', 'Nouveau loyer à partir du 12 févr. 2027.');
    put("/hotel/locataires/{$stay->id}/chambre", ['chambre' => '7', 'loyer' => '380', 'date' => ''])->assertSessionHas('success');
    put("/hotel/locataires/{$stay->id}/caf", ['caf' => 'paid_to_hotel', 'date' => ''])->assertSessionHas('success');

    $stay->refresh();
    expect($stay->currentOccupation?->room->number)->toBe('7')
        ->and($stay->rentOn(jour('2027-02-12'))?->amount_cents)->toBe(38_000)
        ->and($stay->cafStatusOn(jour('2027-02-12')))->toBe(CafStatus::PaidToHotel);
});

it('ne propose plus de modifier un locataire parti', function () {
    $stay = Stay::factory()->inRoom(Room::factory()->create(), 45_000, '2026-01-01', '2026-12-31')->create();

    expect($stay->status)->toBe(StayStatus::Ended);
    get("/hotel/locataires/{$stay->id}")->assertOk();
    get("/hotel/locataires/{$stay->id}/loyer")->assertNotFound();
});

it('n’envoie que des prénoms et initiales dans les listes', function (string $adresse) {
    entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Nomsecret', 'phone' => '0600000000']));

    get($adresse)->assertOk()->assertDontSee('Nomsecret')->assertDontSee('0600000000')->assertSee('N.');
})->with(['/hotel', '/hotel/factures', '/hotel/encaisser']);

it('montre le nom de famille sur l’écran Locataires, sans le téléphone', function () {
    entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin', 'phone' => '0600000000']));

    get('/hotel/locataires')->assertInertia(fn (Assert $page) => $page->where('presents.0.nom', 'MARTIN Léa'))->assertDontSee('0600000000');
});

it('[38] sert facture et reçu au patron, jamais sans connexion, sans mise en cache', function () {
    entrer();
    $adresses = ['/hotel/factures/'.Invoice::sole()->id.'/pdf', '/hotel/paiements/'.Payment::sole()->id.'/recu'];

    foreach ($adresses as $adresse) {
        $reponse = get($adresse)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($reponse->headers->get('Cache-Control'))->toContain('no-store')->and($reponse->getContent())->toStartWith('%PDF-');
    }

    auth()->logout();
    foreach ($adresses as $adresse) {
        get($adresse)->assertRedirect('/login');
    }
});

it('[38] garde la pièce d’identité privée, sans données cachées, et note chaque ouverture', function () {
    $photo = UploadedFile::fake()->image('cni.jpg', 3000, 2000);
    $avecCommentaire = substr_replace((string) $photo->get(), "\xFF\xFE\x00\x0EGPS-SECRET12", 2, 0);
    post('/hotel/entrer', arrivee(['identite' => UploadedFile::fake()->createWithContent('cni.jpg', $avecCommentaire)]))->assertSessionHasNoErrors();

    $stay = Stay::sole();
    $document = Document::where('type', 'identite')->sole();
    expect($document->contents())->not->toContain('GPS-SECRET')->and(getimagesizefromstring($document->contents())[0] ?? null)->toBe(2000);

    $adresse = "/hotel/locataires/{$stay->id}/identite";
    get($adresse)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(ActivityEntry::where('action', 'hotel.identite.ouverte')->count())->toBe(1);

    actingAs(User::factory()->create())->get($adresse)->assertForbidden();
    auth()->logout();
    get($adresse)->assertRedirect('/login');
});

it('refuse un fichier qui n’est pas une photo', function () {
    post('/hotel/entrer', arrivee(['identite' => UploadedFile::fake()->createWithContent('cni.jpg', '<?php echo 1;')]))->assertSessionHasErrors('identite');

    expect(Stay::count())->toBe(0);
});

it('refuse toute action à un compte sans la permission', function () {
    $stay = entrer();
    $rendu = Refund::create(['stay_id' => $stay->id, 'amount_cents' => 100, 'method' => 'cash', 'refunded_on' => '2027-01-12', 'reason' => 'overpayment']);
    $etatDesLieux = Inspection::sole();
    $element = $etatDesLieux->items()->create(['element' => 'floor', 'label' => 'Sol', 'position' => 1]);
    $photo = Document::create(['documentable_type' => $element->getMorphClass(), 'documentable_id' => $element->id, 'type' => InspectionItem::PHOTO, 'path' => 'x', 'sha256' => str_repeat('0', 64), 'generated_at' => now()]);
    $contrat = Contract::create(['number' => 'C-2027-0001', 'stay_id' => $stay->id, 'mode' => 'screen', 'print_data' => []]);
    $ids = ['inspection' => $etatDesLieux->id, 'item' => $element->id, 'document' => $photo->id, 'stay' => $stay->id, 'invoice' => Invoice::sole()->id, 'payment' => Payment::sole()->id, 'deposit' => $stay->deposit?->id, 'contract' => $contrat->id, 'refund' => $rendu->id, 'room' => $stay->currentOccupation?->room->number, 'quoi' => 'loyer', 'alert' => fake()->uuid()];
    actingAs(User::factory()->create());

    $routes = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route) => str_starts_with($route->uri(), 'hotel'));
    expect($routes->count())->toBeGreaterThan(25);
    foreach ($routes as $route) {
        $adresse = preg_replace_callback('/\{(\w+)\}/', fn (array $m): string => (string) $ids[$m[1]], $route->uri());
        call($route->methods()[0], '/'.$adresse)->assertForbidden();
    }
});
