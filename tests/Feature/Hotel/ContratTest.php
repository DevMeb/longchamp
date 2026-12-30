<?php

use App\Alerts\Models\Alert;
use App\Documents\Models\Document;
use App\Hotel\Actions\CancelCheckIn;
use App\Hotel\Actions\ChangeUsualCaf;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Actions\GenerateAlerts;
use App\Hotel\Actions\ReserveStay;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\SetGuardian;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\ItemState;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractDirectory;
use App\Hotel\Services\HotelDocuments;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

// Décision du 30/12/2026 : un seul document à signer, contrat + règlement + état des lieux. Un mois renouvelable.

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

/** Entré, état des lieux commencé : prêt à signer. */
function arrivant(): Stay
{
    $stay = entrer(person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), room: Room::factory()->create(['number' => '4']), etatDesLieux: false);
    app(StartInspection::class)->handle($stay);

    return $stay->refresh();
}

function empreinteContrat(Stay $stay): string
{
    return app(ContractDirectory::class)->fingerprint(Stay::findOrFail($stay->id));
}

function signatureContrat(): UploadedFile
{
    $image = imagecreatetruecolor(600, 200);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imagefilledrectangle($image, 50, 100, 349, 103, 0);
    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent('signature.png', (string) ob_get_clean());
}

/**
 * @param  array<string, mixed>  $change
 * @return TestResponse<Response>
 */
function signerContrat(Stay $stay, array $change = []): TestResponse
{
    return post("/hotel/locataires/{$stay->id}/contrat", ['mode' => 'screen', 'empreinte' => empreinteContrat($stay), 'signature' => signatureContrat(), ...$change]);
}

it('signe une seule fois le contrat, le règlement et l’état des lieux', function () {
    $stay = arrivant();
    $inspection = Inspection::sole();
    app(UpdateInspection::class)->item($inspection->items()->where('label', 'Matelas')->sole(), ItemState::Worn, 'Tache au milieu');
    get("/hotel/etats-des-lieux/{$inspection->id}")->assertInertia(fn (Assert $page) => $page->where('avec_contrat', true));
    get("/hotel/locataires/{$stay->id}/contrat")->assertInertia(fn (Assert $page) => $page->component('Hotel/Contrat')
        ->where('contrat.contenu.articles.2.textes.0', 'La location commence le 12 janvier 2027, pour un mois.')
        ->has('contrat.contenu.reglement', 5)->where('contrat.contenu.etat_des_lieux.cles', 1)->where('contrat.signe', null));

    signerContrat($stay)->assertSessionHas('success', 'Contrat signé.');
    signerContrat($stay);

    $contrat = Contract::sole();
    $inspection->refresh();
    expect([$contrat->number, $contrat->inspection_id, $contrat->mode])->toBe(['C-2027-0001', $inspection->id, InspectionMode::Screen])
        ->and($contrat->completed_at)->not->toBeNull()
        ->and($inspection->isDone())->toBeTrue()
        ->and(Storage::disk('local')->allFiles('signatures'))->toHaveCount(2);

    $pdf = app(HotelDocuments::class)->contract($contrat)->contents();
    expect($pdf)->toContain('Atkinson')->and(Document::where('type', 'contrat')->sole()->number)->toBe('C-2027-0001')
        ->and($contrat->print_data['etat_des_lieux']['elements'])->toContainEqual(['titre' => 'Matelas', 'etat' => 'Usé', 'remarque' => 'Tache au milieu']);
    get("/hotel/contrats/{$contrat->id}/pdf")->assertOk();
    get("/hotel/etats-des-lieux/{$inspection->id}")->assertInertia(fn (Assert $page) => $page->where('avec_contrat', false)->where('etat_des_lieux.contrat', $contrat->id));
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page->has('locataire.contrats', 1));
});

it('tient en trois pages : contrat, règlement, état des lieux et signature', function () {
    Establishment::current()->update(['legal_name' => 'Société Fictive au Nom Assez Long', 'rcs' => '123 456 789 R.C.S. Paris', 'phone' => '01 00 00 00 00 · 06 00 00 00 00', 'email' => 'contact@hotel-fictif.test', 'address' => '1234 avenue du Général Fictif de la Longue Rue, 77000 Ville-Fictive-sur-Marne']);
    foreach (['signature_path' => 'signature.jpg', 'stamp_path' => 'cachet.jpg'] as $champ => $fichier) {
        Storage::disk('local')->put($fichier, (string) UploadedFile::fake()->image($fichier, 1000, 420)->get());
        Establishment::current()->update([$champ => $fichier]);
    }
    $stay = arrivant();
    // Le projet porte en plus un bandeau
    expect(get("/hotel/locataires/{$stay->id}/contrat/projet")->getContent())->toContain('/Count 3');

    signerContrat($stay);
    expect(app(HotelDocuments::class)->contract(Contract::sole())->contents())->toContain('/Count 3')
        ->and(get('/hotel/reglement/pdf')->getContent())->toContain('/Count 1');
});

it('ne se signe pas tant que le texte n’est pas validé, mais se lit', function () {
    config(['contrat.valide' => false]);
    $stay = arrivant();

    signerContrat($stay)->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'pas encore validé'));
    expect(Contract::count())->toBe(0)->and(Inspection::sole()->isClosed())->toBeFalse()->and(Storage::disk('local')->allFiles('signatures'))->toBe([]);
    get('/hotel/etats-des-lieux/'.Inspection::sole()->id)->assertInertia(fn (Assert $page) => $page->where('avec_contrat', false));
    get("/hotel/locataires/{$stay->id}/contrat")->assertInertia(fn (Assert $page) => $page->where('contrat.valide', false));
    get("/hotel/locataires/{$stay->id}/contrat/projet")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    get('/hotel/reglement/pdf')->assertNotFound();
    expect(Document::where('type', 'contrat')->count())->toBe(0);
});

it('demande l’état des lieux d’abord, sauf pour un locataire déjà là', function () {
    $arrivant = entrer(etatDesLieux: false);
    signerContrat($arrivant)->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'd’abord l’état des lieux'));

    $dejaLa = app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::None, 0);
    signerContrat($dejaLa)->assertSessionHas('success');
    $contrat = Contract::sole();
    expect($contrat->inspection_id)->toBeNull()
        ->and($contrat->print_data['articles'][2]['textes'][0])->toBe('Le locataire occupe la chambre depuis le 1er mars 2025. La location est d’un mois renouvelable.')
        ->and($contrat->print_data['articles'][5]['textes'][0])->toContain('signé à part')
        ->and(app(HotelDocuments::class)->contract($contrat)->contents())->toContain('Atkinson');
});

it('refuse de signer ce qui a changé depuis la lecture, sans rien garder', function (Closure $changer) {
    $stay = arrivant();
    $lue = empreinteContrat($stay);
    $changer($stay);

    signerContrat($stay, ['empreinte' => $lue])->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'a changé'));
    expect(Contract::count())->toBe(0)->and(Inspection::sole()->isClosed())->toBeFalse()->and(Storage::disk('local')->allFiles('signatures'))->toBe([]);
})->with([
    'nom' => fn (Stay $stay) => app(CorrectTenant::class)->handle($stay, 'Léa', 'Martinet', null, null, null),
    'caution' => fn (Stay $stay) => app(CorrectTenant::class)->handle($stay, 'Léa', 'Martin', null, 25_000, null),
    'clés' => fn (Stay $stay) => app(UpdateInspection::class)->handedOver(Inspection::sole(), keys: 2),
]);

it('refuse une signature vide, et ne laisse rien', function () {
    $stay = arrivant();
    $vide = imagecreatetruecolor(600, 200);
    imagefill($vide, 0, 0, (int) imagecolorallocate($vide, 255, 255, 255));
    ob_start();
    imagepng($vide);
    signerContrat($stay, ['signature' => UploadedFile::fake()->createWithContent('signature.png', (string) ob_get_clean())])->assertSessionHas('error', 'La signature est vide. Faites signer dans le cadre.');
    signerContrat($stay, ['signature' => null])->assertSessionHasErrors('signature');

    expect(Contract::count())->toBe(0)->and(Inspection::sole()->isClosed())->toBeFalse();
});

it('se signe sur papier, et se termine avec la photo', function () {
    $stay = arrivant();
    signerContrat($stay, ['mode' => 'paper', 'signature' => null])->assertSessionHas('success');
    $contrat = Contract::sole();
    $alertes = function (): array {
        app(GenerateAlerts::class)->handle();

        return Alert::whereNull('read_at')->pluck('type')->unique()->values()->all();
    };
    expect($contrat->completed_at)->toBeNull()->and(Inspection::sole()->isDone())->toBeTrue()->and($alertes())->toBe(['hotel.contrat']);

    post("/hotel/contrats/{$contrat->id}/papier", ['photo' => UploadedFile::fake()->image('page.jpg', 800, 1100)])->assertSessionHas('success');
    $page = $contrat->pages()->sole();
    get("/hotel/contrats/{$contrat->id}/photos/{$page->id}")->assertOk();
    expect($contrat->refresh()->completed_at)->not->toBeNull()->and($alertes())->toBe([]);
});

it('écrit le nom du tuteur quand c’est lui qui signe', function () {
    $stay = arrivant();
    app(SetGuardian::class)->handle($stay, 'UDAF Fictive', null, [['nom' => 'Mme A', 'email' => 'a@udaf.test']]);
    signerContrat($stay, ['tuteur' => 'Mme Référente'])->assertSessionHas('success');

    $contrat = Contract::sole();
    expect($contrat->print_data['signataire'])->toBe('Mme Référente');
    get("/hotel/contrats/{$contrat->id}/pdf/voir")->assertInertia(fn (Assert $page) => $page->where('tuteur.adresses', ['a@udaf.test'])->where('fichier', 'CONTRAT MARTIN C-2027-0001'));
});

it('se refait sous un nouveau numéro ; l’ancien garde son texte', function () {
    $stay = arrivant();
    signerContrat($stay);
    $ancien = Contract::sole();
    app(ChangeUsualCaf::class)->handle($stay, 10_000);
    app(CorrectTenant::class)->handle($stay, 'Léa', 'Martinet', null, null, null);
    expect($ancien->refresh()->print_data['locataire'])->toBe('Léa Martin');

    post("/hotel/contrats/{$ancien->id}/refaire")->assertSessionHas('success');
    signerContrat($stay)->assertSessionHas('success');

    $nouveau = Contract::valid()->sole();
    expect($nouveau->number)->toBe('C-2027-0002')->and($nouveau->print_data['locataire'])->toBe('Léa Martinet')
        ->and($nouveau->inspection_id)->toBe($ancien->inspection_id)->and($ancien->refresh()->cancelled_at)->not->toBeNull();
    get("/hotel/contrats/{$ancien->id}/pdf")->assertOk();
});

it('est annulé avec l’entrée, et se lit dès la réservation', function () {
    $stay = arrivant();
    signerContrat($stay);
    app(CancelCheckIn::class)->handle($stay);
    expect(Contract::sole()->cancelled_at)->not->toBeNull();

    $reservation = app(ReserveStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2027-01-20'), CafStatus::None, 30_000);
    get("/hotel/locataires/{$reservation->id}/contrat/projet")->assertOk();
    get("/hotel/locataires/{$reservation->id}/contrat")->assertNotFound();
    signerContrat($reservation)->assertSessionHas('error');
    get('/hotel/reglement/pdf')->assertOk();
});
