<?php

use App\Activity\Models\ActivityEntry;
use App\Documents\Models\Document;
use App\Hotel\Actions\AddInspectionPhoto;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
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
        ->and($inspection->keys_count)->toBeNull()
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

function photographier(InspectionItem $item): Document
{
    return app(AddInspectionPhoto::class)->handle($item, (string) UploadedFile::fake()->image('mur.jpg', 400, 300)->get());
}

it('ouvre l’état des lieux depuis la fiche du locataire', function () {
    $stay = entrer(etatDesLieux: false);

    post("/hotel/locataires/{$stay->id}/etat-des-lieux")->assertRedirect('/hotel/etats-des-lieux/'.Inspection::sole()->id);
});

it('enregistre un état, une remarque et les clés', function () {
    $inspection = commencer();
    $matelas = element($inspection, 'Matelas');

    putJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$matelas->id}", ['etat' => 'worn', 'remarque' => 'Tache au milieu'])->assertNoContent();
    putJson("/hotel/etats-des-lieux/{$inspection->id}", ['cles' => 2])->assertNoContent();

    expect($matelas->refresh()->state)->toBe(ItemState::Worn)
        ->and($matelas->note)->toBe('Tache au milieu')
        ->and($inspection->refresh()->keys_count)->toBe(2)
        ->and((string) json_encode(ActivityEntry::all()))->not->toContain('Tache au milieu');
});

it('refuse un état inconnu, une remarque trop longue et trop de clés', function () {
    $inspection = commencer();
    $adresse = "/hotel/etats-des-lieux/{$inspection->id}";
    $sol = element($inspection, 'Sol');

    putJson("{$adresse}/elements/{$sol->id}", ['etat' => 'neuf'])->assertUnprocessable()->assertJsonValidationErrors('etat');
    putJson("{$adresse}/elements/{$sol->id}", ['etat' => 'good', 'remarque' => str_repeat('a', 301)])->assertUnprocessable()->assertJsonValidationErrors('remarque');
    putJson($adresse, ['cles' => 11])->assertUnprocessable()->assertJsonValidationErrors('cles');
});

it('garde une photo, puis la retire avec son fichier', function () {
    $inspection = commencer();
    $sol = element($inspection, 'Sol');

    $id = postJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$sol->id}/photos", ['photo' => UploadedFile::fake()->image('sol.jpg', 800, 600)])
        ->assertCreated()->json('id');
    get("/hotel/etats-des-lieux/{$inspection->id}/photos/{$id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');

    deleteJson("/hotel/etats-des-lieux/{$inspection->id}/photos/{$id}")->assertNoContent();
    expect($sol->photos()->count())->toBe(0)->and(Storage::disk('local')->allFiles('etats-des-lieux'))->toBe([]);
});

it('refuse un fichier qui n’est pas une photo', function () {
    $inspection = commencer();

    postJson("/hotel/etats-des-lieux/{$inspection->id}/elements/{$inspection->items->first()?->id}/photos", ['photo' => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
});

it('limite à 2 photos par élément et 20 par état des lieux', function () {
    $inspection = commencer();
    $image = ['photo' => UploadedFile::fake()->image('a.jpg', 40, 30)];
    $items = $inspection->items;
    $adresse = fn (int $rang): string => "/hotel/etats-des-lieux/{$inspection->id}/elements/{$items[$rang]?->id}/photos";

    postJson($adresse(0), $image)->assertCreated();
    postJson($adresse(0), $image)->assertCreated();
    postJson($adresse(0), $image)->assertUnprocessable()->assertJson(['message' => 'Pas plus de 2 photos par élément.']);
    foreach (range(1, 9) as $rang) {
        photographier($items[$rang]);
        photographier($items[$rang]);
    }
    postJson($adresse(10), $image)->assertUnprocessable()->assertJson(['message' => 'Pas plus de 20 photos.']);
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
