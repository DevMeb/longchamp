<?php

namespace Database\Factories\Hotel;

use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Room;
use App\Hotel\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Room> */
class RoomFactory extends Factory
{
    protected $model = Room::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => (string) fake()->unique()->numberBetween(1, 9999),
            'zone_id' => fn () => $this->zone(ZoneCode::FirstFloor),
            'private_wc' => false,
            'shared_kitchen_wc' => false,
            'price_single_cents' => 40_000,
            'price_double_cents' => 48_000,
        ];
    }

    public function inZone(ZoneCode $zone): static
    {
        return $this->state(fn (): array => ['zone_id' => $this->zone($zone)]);
    }

    private function zone(ZoneCode $zone): int
    {
        return Zone::firstOrCreate(
            ['code' => $zone->value],
            ['name' => $zone->label(), 'position' => $zone->position()],
        )->id;
    }
}
