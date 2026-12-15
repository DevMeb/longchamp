<?php

use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Règles tenues par la base elle-même, même si le code se trompe.

uses(RefreshDatabase::class);

it('refuse deux occupants en même temps dans une chambre', function () {
    $room = Room::factory()->create();
    Stay::factory()->inRoom($room, 45_000, '2026-11-01')->create();

    expect(fn () => Stay::factory()->inRoom($room, 45_000, '2026-12-01')->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('accepte plusieurs occupants l’un après l’autre', function () {
    $room = Room::factory()->create();
    Stay::factory()->inRoom($room, 60_000, '2024-10-01', '2025-02-28')->create();
    Stay::factory()->inRoom($room, 60_000, '2025-03-01', '2026-01-31')->create();
    Stay::factory()->inRoom($room, 65_000, '2026-02-03')->create();

    expect($room->occupations()->count())->toBe(3);
});

it('refuse deux séjours actifs pour une personne, mais accepte son retour', function () {
    $person = Person::factory()->create();
    Stay::factory()->for($person)->create(['status' => StayStatus::Ended]);
    Stay::factory()->for($person)->create(['status' => StayStatus::Ended]);
    Stay::factory()->for($person)->create();

    expect(fn () => Stay::factory()->for($person)->create())->toThrow(UniqueConstraintViolationException::class);
});

it('refuse deux factures du même type pour la même période d’un séjour', function () {
    $facture = fn (string $numero, string $type = 'rent'): array => [
        'number' => $numero, 'stay_id' => Stay::first()?->id, 'kind' => $type, 'period_start' => '2027-01-12',
        'period_end' => '2027-02-11', 'issue_date' => '2027-01-07', 'due_date' => '2027-01-12',
    ];
    Stay::factory()->create();
    DB::table('hotel_invoices')->insert($facture('2027-0001'));
    DB::table('hotel_invoices')->insert($facture('2027-0002', 'extra'));

    expect(fn () => DB::table('hotel_invoices')->insert($facture('2027-0003')))
        ->toThrow(UniqueConstraintViolationException::class);

    // Annulée : la période peut être refaite, une fois
    DB::table('hotel_invoices')->where('number', '2027-0001')->update(['cancelled_at' => now()]);
    DB::table('hotel_invoices')->insert($facture('2027-0004'));
    expect(fn () => DB::table('hotel_invoices')->insert($facture('2027-0005')))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuse d’effacer une chambre ou une personne qui a un séjour', function () {
    $room = Room::factory()->create();
    $stay = Stay::factory()->inRoom($room, 45_000, '2026-11-01')->create();

    expect(fn () => $room->delete())->toThrow(QueryException::class)
        ->and(fn () => $stay->person()->delete())->toThrow(QueryException::class);
});

it('ne stocke aucune date de naissance', function () {
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        expect(implode(' ', Schema::getColumnListing($table)))->not->toMatch('/birth|naissance/i');
    }
});

it('accepte une nouvelle caution seulement si la précédente est annulée', function () {
    $stay = Stay::factory()->create();
    $caution = ['stay_id' => $stay->id, 'amount_cents' => 30_000, 'method' => 'cash', 'received_on' => '2026-12-26'];
    DB::table('hotel_deposits')->insert($caution);
    expect(fn () => DB::table('hotel_deposits')->insert($caution))->toThrow(UniqueConstraintViolationException::class);

    DB::table('hotel_deposits')->update(['cancelled_at' => now()]);
    DB::table('hotel_deposits')->insert($caution);
    expect(DB::table('hotel_deposits')->count())->toBe(2);
});
