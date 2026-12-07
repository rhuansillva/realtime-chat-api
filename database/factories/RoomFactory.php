<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'description' => fake()->sentence(),
            'owner_id' => User::factory(),
        ];
    }

    public function withMembers(User ...$users): static
    {
        return $this->afterCreating(function (Room $room) use ($users) {
            $room->members()->syncWithoutDetaching(
                collect([$room->owner_id, ...array_map(fn (User $u) => $u->id, $users)])->unique()->all()
            );
        });
    }
}
