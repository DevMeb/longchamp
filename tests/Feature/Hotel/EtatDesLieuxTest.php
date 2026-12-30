<?php

use App\Activity\Models\ActivityEntry;
use App\Alerts\Models\Alert;
use App\Documents\Models\Document;
use App\Hotel\Actions\AddInspectionPhoto;
use App\Hotel\Actions\CancelCheckIn;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Actions\RedoInspection;
use App\Hotel\Actions\ResumeStay;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveInspectionPdf;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Models\User;
use App\Settings\Models\Establishment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travelTo;

// État des lieux d'entrée (conception du 19/12/2026, § 3).

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Queue::fake();
    Storage::fake('local');
    etablissementFictif();
    actingAs(User::factory()->patron()->create());
});

/** État des lieux commencé, pas terminé, pour un locataire qui vient d'entrer. */
function commencer(?Stay $stay = null): Inspection
{
    return app(StartInspection::class)->handle($stay ?? entrer(etatDesLieux: false));
}

it('commence avec tout sur « Bon », selon l’équipement de la chambre', function (bool $wc, int $nombre) {
    $inspection = commencer(entrer(room: Room::factory()->create(['private_wc' => $wc]), etatDesLieux: false));

    $titres = $inspection->items->pluck('label');
    expect($titres)->toHaveCount($nombre)
        ->and($titres->first())->toBe('Propreté générale')
        ->and($titres->last())->toBe('Autre')
        ->and($titres->contains('Lavabo, douche et WC'))->toBe($wc)
        ->and($inspection->items->every(fn ($item): bool => $item->state === ItemState::Good))->toBeTrue()
        ->and([$inspection->keys_count, $inspection->badges_count])->toBe([1, 1])
        ->and($inspection->isClosed())->toBeFalse();
})->with(['sans WC' => [false, 15], 'avec WC' => [true, 16]]);

it('reprend celui qui est déjà commencé', function () {
    $stay = entrer(etatDesLieux: false);

    expect(commencer($stay)->id)->toBe(commencer($stay)->id)->and(Inspection::count())->toBe(1);
});

it('refuse de commencer pour un locataire parti', function () {
    $stay = entrer(etatDesLieux: false);
    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);

    expect(fn () => commencer($stay))->toThrow(HotelRuleException::class, 'Ce locataire est parti.');
});

it('la base refuse deux états des lieux valables pour la même occupation', function () {
    $inspection = commencer();
    $copie = ['stay_room_id' => $inspection->stay_room_id, 'direction' => InspectionDirection::Entry];

    expect(fn () => Inspection::create($copie))->toThrow(UniqueConstraintViolationException::class);
    $inspection->update(['cancelled_at' => now()]);
    expect(Inspection::create($copie)->exists)->toBeTrue();
});

function element(Inspection $inspection, string $titre): InspectionItem
{
    return $inspection->items()->where('label', $titre)->firstOrFail();
}

/** Clé d'envoi d'une photo, comme l'écran en fabrique. */
function cle(): string
{
    return Str::lower(Str::random(30));
}

function photographier(InspectionItem $item): Document
{
    return app(AddInspectionPhoto::class)->handle($item, (string) UploadedFile::fake()->image('mur.jpg', 400, 300)->get(), cle());
}

it('ouvre l’état des lieux depuis la fiche du locataire', function () {
    $stay = entrer(etatDesLieux: false);

    post("/hotel/locataires/{$stay->id}/etat-des-lieux")->assertRedirect('/hotel/etats-des-lieux/'.Inspection::sole()->id);
});

it('enregistre un état, une remarque, les clés et les badges', function () {
    $inspection = commencer();
    $matelas = element($inspection, 'Matelas');

    putJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$matelas->id}", ['etat' => 'worn', 'remarque' => 'Tache au milieu'])->assertNoContent();
    putJson("/hotel/etats-des-lieux/{$inspection->id}", ['cles' => 2])->assertNoContent();
    putJson("/hotel/etats-des-lieux/{$inspection->id}", ['badges' => 0])->assertNoContent();

    expect($matelas->refresh()->state)->toBe(ItemState::Worn)
        ->and($matelas->note)->toBe('Tache au milieu')
        ->and([$inspection->refresh()->keys_count, $inspection->badges_count])->toBe([2, 0])
        ->and((string) json_encode(ActivityEntry::all()))->not->toContain('Tache au milieu');
});

it('refuse un état inconnu, une remarque trop longue et trop de clés', function () {
    $inspection = commencer();
    $adresse = "/hotel/etats-des-lieux/{$inspection->id}";
    $sol = element($inspection, 'Sol');

    putJson("{$adresse}/elements/{$sol->id}", ['etat' => 'neuf'])->assertUnprocessable()->assertJsonValidationErrors('etat');
    putJson("{$adresse}/elements/{$sol->id}", ['etat' => 'good', 'remarque' => str_repeat('a', 301)])->assertUnprocessable()->assertJsonValidationErrors('remarque');
    putJson($adresse, ['cles' => 11])->assertUnprocessable()->assertJsonValidationErrors('cles');
    putJson($adresse, ['badges' => 11])->assertUnprocessable()->assertJsonValidationErrors('badges');
    putJson($adresse, [])->assertUnprocessable();
});

it('garde une photo, puis la retire avec son fichier', function () {
    $inspection = commencer();
    $sol = element($inspection, 'Sol');

    $id = postJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$sol->id}/photos", ['cle' => cle(), 'photo' => UploadedFile::fake()->image('sol.jpg', 800, 600)])
        ->assertCreated()->json('id');
    get("/hotel/etats-des-lieux/{$inspection->id}/photos/{$id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');

    deleteJson("/hotel/etats-des-lieux/{$inspection->id}/photos/{$id}")->assertNoContent();
    expect($sol->photos()->count())->toBe(0)->and(Storage::disk('local')->allFiles('etats-des-lieux'))->toBe([]);
});

it('refuse un fichier qui n’est pas une photo', function () {
    $inspection = commencer();

    postJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$inspection->items->first()?->id}/photos", ['cle' => cle(), 'photo' => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
});

it('limite à 2 photos par élément et 20 par état des lieux', function () {
    $inspection = commencer();
    $image = fn (): array => ['cle' => cle(), 'photo' => UploadedFile::fake()->image('a.jpg', 40, 30)];
    $items = $inspection->items;
    $adresse = fn (int $rang): string => "/hotel/etats-des-lieux/{$inspection->id}/elements/{$items[$rang]->id}/photos";

    postJson($adresse(0), $image())->assertCreated();
    postJson($adresse(0), $image())->assertCreated();
    postJson($adresse(0), $image())->assertUnprocessable()->assertJson(['message' => 'Pas plus de 2 photos par élément.']);
    foreach (range(1, 9) as $rang) {
        photographier($items[$rang]);
        photographier($items[$rang]);
    }
    postJson($adresse(10), $image())->assertUnprocessable()->assertJson(['message' => 'Pas plus de 20 photos.']);
});

it('refuse l’élément ou la photo d’un autre état des lieux', function () {
    $mien = commencer();
    $autre = commencer();
    $sol = element($autre, 'Sol');
    $photo = photographier($sol);

    putJson("/hotel/etats-des-lieux/{$mien->id}/elements/{$sol->id}", ['etat' => 'worn'])->assertNotFound();
    get("/hotel/etats-des-lieux/{$mien->id}/photos/{$photo->id}")->assertNotFound();
    deleteJson("/hotel/etats-des-lieux/{$mien->id}/photos/{$photo->id}")->assertNotFound();
    expect($sol->photos()->count())->toBe(1);
});

it('refuse tout changement une fois le locataire sorti ou changé de chambre', function (string $cas) {
    $stay = entrer(etatDesLieux: false);
    $inspection = commencer($stay);
    $sol = element($inspection, 'Sol');
    $cas === 'sorti'
        ? app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash)
        : app(ChangeRoom::class)->handle($stay, Room::factory()->create(), 45_000);
    $message = ['message' => 'Ce locataire n’est plus dans cette chambre : l’état des lieux ne se modifie plus.'];

    putJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$sol->id}", ['etat' => 'worn'])->assertUnprocessable()->assertJson($message);
    putJson("/hotel/etats-des-lieux/{$inspection->id}", ['cles' => 2])->assertUnprocessable()->assertJson($message);
    expect($sol->refresh()->state)->toBe(ItemState::Good);
})->with(['sorti', 'changé de chambre']);

/**
 * « Terminer », comme l'écran l'envoie. Une signature tracée est jointe en mode écran.
 *
 * @param  array<string, mixed>  $change
 * @return TestResponse<Response>
 */
function terminer(Inspection $inspection, string $mode = 'screen', array $change = []): TestResponse
{
    return post("/hotel/etats-des-lieux/{$inspection->id}/terminer", [
        'mode' => $mode,
        'empreinte' => $inspection->refresh()->fingerprint(),
        ...$mode === 'screen' ? ['signature' => UploadedFile::fake()->createWithContent('signature.png', signatureTracee())] : [],
        ...$change,
    ]);
}

function signatureTracee(bool $vide = false): string
{
    $image = imagecreatetruecolor(600, 200);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    if (! $vide) {
        imagefilledrectangle($image, 50, 100, 349, 103, 0);
    }
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/** Prêt à signer : les clés sont notées. */
function pret(?Stay $stay = null): Inspection
{
    $inspection = commencer($stay);
    app(UpdateInspection::class)->handedOver($inspection, keys: 2);

    return $inspection->refresh();
}

it('termine avec une signature, puis ne change plus', function () {
    $inspection = pret();

    terminer($inspection)->assertRedirect("/hotel/etats-des-lieux/{$inspection->id}")->assertSessionHas('success');

    $inspection->refresh();
    expect($inspection->mode)->toBe(InspectionMode::Screen)
        ->and($inspection->isClosed())->toBeTrue()
        ->and($inspection->isDone())->toBeTrue()
        ->and($inspection->signature_sha256)->toBe(hash('sha256', (string) Storage::disk('local')->get((string) $inspection->signature_path)))
        ->and(ActivityEntry::where('action', 'hotel.etat_lieux.termine')->count())->toBe(1);
    putJson("/hotel/etats-des-lieux/{$inspection->id}", ['cles' => 3])->assertUnprocessable()->assertJson(['message' => 'Cet état des lieux est terminé.']);
});

it('demande une signature, ou un motif en cas de refus', function () {
    $inspection = pret();

    terminer($inspection, change: ['signature' => null])->assertSessionHasErrors('signature');
    terminer($inspection, 'refused')->assertSessionHasErrors('motif');
    terminer($inspection, change: ['signature' => UploadedFile::fake()->createWithContent('signature.png', signatureTracee(vide: true))])
        ->assertSessionHas('error', 'La signature est vide. Faites signer dans le cadre.');
    expect($inspection->refresh()->isClosed())->toBeFalse();

    terminer($inspection, 'refused', ['motif' => 'Pressé'])->assertSessionHas('success');
    expect($inspection->refresh()->refusal_reason)->toBe('Pressé')
        ->and($inspection->isDone())->toBeTrue()
        ->and((string) json_encode(ActivityEntry::all()))->not->toContain('Press');
});

it('ne se termine pas sans le nombre de clés et de badges', function () {
    $inspection = commencer();
    $inspection->update(['badges_count' => null]);

    terminer($inspection)->assertSessionHas('error', 'Écrivez combien de clés et de badges vous remettez.');
    expect($inspection->refresh()->isClosed())->toBeFalse();
});

it('refuse de signer un contenu qui a changé depuis le résumé, sans garder la signature', function () {
    $inspection = pret();
    $lue = $inspection->fingerprint();
    app(UpdateInspection::class)->item(element($inspection, 'Sol'), ItemState::Worn, null);

    terminer($inspection, change: ['empreinte' => $lue])->assertSessionHas('error', 'L’état des lieux a changé. Relisez-le, puis faites signer à nouveau.');
    expect($inspection->refresh()->isClosed())->toBeFalse()->and(Storage::disk('local')->allFiles('signatures'))->toBe([]);
});

it('un double appui sur « Terminer » ne fait rien de plus', function () {
    $inspection = pret();
    terminer($inspection);
    $signature = $inspection->refresh()->signature_path;

    terminer($inspection)->assertRedirect("/hotel/etats-des-lieux/{$inspection->id}")->assertSessionMissing('error');
    expect($inspection->refresh()->signature_path)->toBe($signature)->and(Storage::disk('local')->allFiles('signatures'))->toHaveCount(1);
});

it('sur papier, se termine à la première photo, 5 pages au plus', function () {
    $inspection = pret();
    $adresse = "/hotel/etats-des-lieux/{$inspection->id}/papier";
    $photo = fn (): array => ['photo' => UploadedFile::fake()->image('page.jpg', 400, 600)];
    post($adresse, $photo())->assertSessionHas('error');

    terminer($inspection, 'paper');
    expect($inspection->refresh()->isClosed())->toBeTrue()->and($inspection->isDone())->toBeFalse();

    foreach (range(1, 5) as $page) {
        post($adresse, $photo())->assertSessionHas('success');
    }
    post($adresse, $photo())->assertSessionHas('error', 'Pas plus de 5 pages.');
    $page = $inspection->pages()->firstOrFail();
    expect($inspection->refresh()->isDone())->toBeTrue()->and($inspection->pages()->count())->toBe(5);
    get("/hotel/etats-des-lieux/{$inspection->id}/photos/{$page->id}")->assertOk();
});

it('refait un état des lieux en gardant l’ancien lisible', function () {
    $inspection = pret();
    $sol = element($inspection, 'Sol');
    app(UpdateInspection::class)->item($sol, ItemState::Worn, 'Rayé');
    $photo = photographier($sol);
    post("/hotel/etats-des-lieux/{$inspection->id}/refaire")->assertSessionHas('error');
    terminer($inspection);

    post("/hotel/etats-des-lieux/{$inspection->id}/refaire");
    $nouveau = Inspection::valid()->sole();
    $copie = element($nouveau, 'Sol');
    expect($inspection->refresh()->cancelled_at)->not->toBeNull()
        ->and($nouveau->isClosed())->toBeFalse()
        ->and($nouveau->signature_path)->toBeNull()
        ->and([$nouveau->keys_count, $nouveau->badges_count])->toBe([2, 1])
        ->and($nouveau->items)->toHaveCount(15)
        ->and([$copie->state, $copie->note, $copie->photos->count()])->toBe([ItemState::Worn, 'Rayé', 1]);

    // Retirer la photo reprise ne casse pas l'ancien
    deleteJson("/hotel/etats-des-lieux/{$nouveau->id}/photos/{$copie->photos->first()?->id}")->assertNoContent();
    get("/hotel/etats-des-lieux/{$inspection->id}/photos/{$photo->id}")->assertOk();
});

it('annule l’état des lieux avec l’entrée, commencé ou terminé', function (bool $termine) {
    $stay = entrer(etatDesLieux: false);
    $inspection = pret($stay);
    if ($termine) {
        terminer($inspection);
    }

    app(CancelCheckIn::class)->handle($stay);
    expect($inspection->refresh()->cancelled_at)->not->toBeNull();
})->with([false, true]);

/** Texte du PDF, contrôlé sur la vue avant sa conversion. */
function imprime(Inspection $inspection): string
{
    $donnees = app(HotelDocuments::class)->inspectionView($inspection->refresh());

    return view('pdf.etat-des-lieux', [...$donnees, 'etablissement' => Establishment::current(), 'signature' => null, 'cachet' => null])->render();
}

it('imprime l’état des lieux signé, avec remarques, photos et clés', function () {
    $stay = entrer(room: Room::factory()->create(['number' => '8']), person: Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin']), etatDesLieux: false);
    $inspection = pret($stay);
    $sol = element($inspection, 'Sol');
    app(UpdateInspection::class)->item($sol, ItemState::Damaged, 'Trou <b>près</b> du lit');
    photographier($sol);
    terminer($inspection);
    Queue::assertPushed(ArchiveInspectionPdf::class, 1);

    $texte = imprime($inspection);
    expect($texte)->toContain('État des lieux d’entrée', 'Chambre 8', 'Léa Martin', '12 janvier 2027', 'Abîmé', 'Trou &lt;b&gt;près&lt;/b&gt; du lit', 'Remis au locataire : <strong>2 clés, 1 badge</strong>')
        ->and($texte)->not->toContain('<b>près</b>')
        ->and(substr_count($texte, 'data:image/jpeg'))->toBe(1)
        // Signature du locataire (l'en-tête est l'autre image PNG)
        ->and(substr_count($texte, 'data:image/png'))->toBe(2)
        // « Autre » sans remarque : rien à dire
        ->and($texte)->not->toContain('<td>Autre</td>');
});

it('imprime le refus et son motif, ou la place pour signer sur papier', function () {
    $refuse = pret();
    terminer($refuse, 'refused', ['motif' => 'Parti sans attendre']);
    $papier = pret();
    app(UpdateInspection::class)->item(element($papier, 'Autre'), ItemState::Worn, 'Miroir');
    terminer($papier, 'paper');

    expect(imprime($refuse))->toContain('Le locataire n’a pas signé', 'Parti sans attendre')
        ->and(imprime($papier))->toContain('Signé le', '<td>Autre</td>', 'Miroir')
        ->and(imprime($papier))->not->toContain('n’a pas signé');
});

it('archive un seul PDF, même avec 20 photos, et ne le change plus', function () {
    $stay = entrer(etatDesLieux: false);
    $inspection = pret($stay);
    foreach ($inspection->items->take(10) as $item) {
        photographier($item);
        photographier($item);
    }
    get("/hotel/etats-des-lieux/{$inspection->id}/pdf")->assertNotFound();
    terminer($inspection);

    $contenu = get("/hotel/etats-des-lieux/{$inspection->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect($contenu)->toStartWith('%PDF-');

    app(CorrectTenant::class)->handle($stay, 'Autre', 'Nom', null, null, null);
    expect(get("/hotel/etats-des-lieux/{$inspection->id}/pdf")->getContent())->toBe($contenu)
        ->and(Document::where('type', 'etat_des_lieux')->sole()->number)->toBe("EDL-{$inspection->id}")
        ->and(imprime($inspection))->not->toContain('Autre Nom');
});

/** Détail de l'alerte d'état des lieux pas encore lue, ou null. */
function rappel(): ?string
{
    artisan('hotel:alertes')->assertSuccessful();

    return Alert::query()->whereNull('read_at')->where('type', 'hotel.etat_des_lieux')->first()?->data['detail'];
}

it('rappelle l’état des lieux jusqu’à ce qu’il soit terminé', function () {
    $stay = entrer(room: Room::factory()->create(['number' => '8']), etatDesLieux: false);
    expect(rappel())->toBe('Chambre 8.');
    expect(Alert::sole()->data['lien'])->toBe("/hotel/locataires/{$stay->id}");

    $inspection = pret($stay);
    expect(rappel())->toBe('Chambre 8.');
    terminer($inspection, 'paper');
    expect(rappel())->toBe('Chambre 8. Le papier signé est à prendre en photo.');
    post("/hotel/etats-des-lieux/{$inspection->id}/papier", ['photo' => UploadedFile::fake()->image('page.jpg', 400, 600)]);
    expect(rappel())->toBeNull();

    app(RedoInspection::class)->handle($inspection);
    expect(rappel())->toBe('Chambre 8.');
});

it('ne rappelle rien pour un « Déjà là », une arrivée future, un départ ou un changement de chambre', function (string $cas) {
    if ($cas === 'déjà là') {
        app(ResumeStay::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, jour('2025-03-01'), 20, CafStatus::None, openingBalanceCents: 0);
    } else {
        $stay = entrer(arrivee: $cas === 'arrivée future' ? '2027-01-20' : null, etatDesLieux: false);
        match ($cas) {
            'parti' => app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash),
            'changé de chambre' => app(ChangeRoom::class)->handle($stay, Room::factory()->create(), 45_000),
            default => null,
        };
    }

    expect(rappel())->toBeNull();
})->with(['déjà là', 'arrivée future', 'parti', 'changé de chambre']);

it('montre sur la fiche où en est l’état des lieux', function () {
    $stay = entrer(etatDesLieux: false);
    $etape = fn (?string $etape, bool $rappeler, int $nombre) => get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page
        ->where('locataire.etat_des_lieux.etape', $etape)->where('locataire.etat_des_lieux.rappeler', $rappeler)->has('locataire.etat_des_lieux.liste', $nombre));
    $etape('a_faire', true, 0);
    get("/hotel/entrer/{$stay->id}/termine")->assertInertia(fn (Assert $page) => $page->where('etat_des_lieux.etape', 'a_faire'));

    $inspection = pret($stay);
    $etape('en_cours', true, 0);
    terminer($inspection, 'paper');
    $etape('papier', true, 1);
    post("/hotel/etats-des-lieux/{$inspection->id}/papier", ['photo' => UploadedFile::fake()->image('page.jpg', 400, 600)]);
    $etape('fait', false, 1);
    app(RedoInspection::class)->handle($inspection);
    $etape('en_cours', true, 1);
    get("/hotel/locataires/{$stay->id}")->assertInertia(fn (Assert $page) => $page
        ->where('locataire.etat_des_lieux.liste.0.remplace', true)->has('locataire.etat_des_lieux.liste.0.pages', 1)->where('locataire.etat_des_lieux.liste.0.date', '12 janv. 2027'));

    app(CheckOut::class)->handle($stay, HotelCalendar::today(), null, PaymentMethod::Cash);
    $etape(null, false, 1);
});

it('donne à l’écran tout ce qu’il faut pour reprendre', function () {
    $inspection = pret();
    $photo = photographier(element($inspection, 'Propreté générale'));

    get("/hotel/etats-des-lieux/{$inspection->id}")->assertInertia(fn (Assert $page) => $page
        ->component('Hotel/EtatDesLieux')
        ->where('etat_des_lieux.etape', 'en_cours')
        ->where('etat_des_lieux.cles', 2)
        ->where('etat_des_lieux.badges', 1)
        ->where('etat_des_lieux.empreinte', $inspection->fingerprint())
        ->where('etat_des_lieux.elements.0.titre', 'Propreté générale')
        ->where('etat_des_lieux.elements.0.photos', [$photo->id])
        ->where('etat_des_lieux.elements.14.autre', true));
});

it('ne garde qu’une photo quand le même envoi arrive deux fois', function () {
    $inspection = commencer();
    $adresse = "/hotel/etats-des-lieux/{$inspection->id}/elements/".element($inspection, 'Sol')->id.'/photos';
    $envoi = fn (): array => ['cle' => str_repeat('a', 30), 'photo' => UploadedFile::fake()->image('sol.jpg', 80, 60)];

    $premier = postJson($adresse, $envoi())->assertCreated()->json('id');
    expect(postJson($adresse, $envoi())->assertCreated()->json('id'))->toBe($premier)
        ->and(Document::where('type', InspectionItem::PHOTO)->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('etats-des-lieux'))->toHaveCount(1);
    postJson($adresse, ['photo' => UploadedFile::fake()->image('sol.jpg', 80, 60)])->assertJsonValidationErrors('cle');
});

it('refuse une photo sur l’élément d’un autre, et cache ses pages signées', function () {
    $mien = commencer();
    $autre = pret();
    postJson("/hotel/etats-des-lieux/{$mien->id}/elements/".element($autre, 'Sol')->id.'/photos', ['cle' => cle(), 'photo' => UploadedFile::fake()->image('a.jpg', 40, 30)])->assertNotFound();
    terminer($autre, 'paper');
    post("/hotel/etats-des-lieux/{$autre->id}/papier", ['photo' => UploadedFile::fake()->image('page.jpg', 400, 600)]);

    get("/hotel/etats-des-lieux/{$mien->id}/photos/{$autre->pages()->sole()->id}")->assertNotFound();
});

it('garde le texte d’un état des lieux signé avant les badges, et repart avec un badge quand on le refait', function () {
    $inspection = pret();
    terminer($inspection);
    $inspection->refresh()->update(['badges_count' => null, 'print_data' => array_diff_key($inspection->print_data ?? [], ['badges' => 0])]);

    $texte = imprime($inspection);
    expect($texte)->toContain('Clés remises : <strong>2</strong>')
        ->and(str_contains($texte, 'badge'))->toBeFalse();

    post("/hotel/etats-des-lieux/{$inspection->id}/refaire");
    $nouveau = Inspection::valid()->sole();
    expect([$nouveau->keys_count, $nouveau->badges_count])->toBe([2, 1]);
});
