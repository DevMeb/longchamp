<?php

use App\Hotel\Actions\CheckOut;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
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
