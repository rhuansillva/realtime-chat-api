<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_paginated_by_cursor_with_before(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->withMembers($user)->create();
        $ids = Message::factory()->count(5)->for($room)->for($user)->create()->pluck('id');
        Message::factory()->count(3)->create();

        Sanctum::actingAs($user);

        $first = $this->getJson("/api/v1/rooms/{$room->id}/messages?limit=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $ids[4])
            ->assertJsonPath('data.1.id', $ids[3])
            ->assertJsonPath('meta.has_more', true)
            ->assertJsonPath('meta.next_before', $ids[3]);

        $this->getJson("/api/v1/rooms/{$room->id}/messages?limit=2&before=".$first->json('meta.next_before'))
            ->assertJsonPath('data.0.id', $ids[2])
            ->assertJsonPath('data.1.id', $ids[1]);

        $this->getJson("/api/v1/rooms/{$room->id}/messages?limit=2&before={$ids[1]}")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ids[0])
            ->assertJsonPath('meta.has_more', false)
            ->assertJsonPath('meta.next_before', null);
    }

    public function test_history_includes_author(): void
    {
        $user = User::factory()->create(['name' => 'Carla']);
        $room = Room::factory()->withMembers($user)->create();
        Message::factory()->for($room)->for($user)->create(['body' => 'oi']);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/rooms/{$room->id}/messages")
            ->assertJsonPath('data.0.body', 'oi')
            ->assertJsonPath('data.0.user.name', 'Carla');
    }

    public function test_history_requires_membership(): void
    {
        $room = Room::factory()->withMembers()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/rooms/{$room->id}/messages")->assertForbidden();
    }

    public function test_history_validates_limit(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->withMembers($user)->create();
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/rooms/{$room->id}/messages?limit=500")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('limit');
    }
}
