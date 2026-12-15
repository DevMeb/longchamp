<?php

namespace Database\Factories\Hotel;

use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Stay> */
class StayFactory extends Factory
{
    protected $model = Stay::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'kind' => StayKind::Monthly,
            'status' => StayStatus::Active,
            'start_date' => '2026-11-12',
            'billing_day' => 12,
            'billing_starts_on' => '2026-11-12',
        ];
    }

    /** Séjour dans une chambre à un loyer donné ; terminé si une date de fin est fournie. */
    public function inRoom(Room $room, int $rentCents, string $from, ?string $to = null): static
    {
        return $this
            ->state([
                'status' => $to === null ? StayStatus::Active : StayStatus::Ended,
                'start_date' => $from,
                'billing_day' => CarbonImmutable::parse($from)->day,
                'billing_starts_on' => $from,
                'end_date' => $to,
            ])
            ->afterCreating(function (Stay $stay) use ($room, $rentCents, $from, $to): void {
                $stay->occupations()->create(['room_id' => $room->id, 'from_date' => $from, 'to_date' => $to]);
                $stay->rents()->create(['amount_cents' => $rentCents, 'unit' => 'month', 'effective_from' => $from]);
            });
    }
}
