<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_becomes_member_of_new_room(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $response = $this->postJson('/api/v1/rooms', ['name' => 'Geral', 'description' => 'Sala geral']);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Geral')
            ->assertJsonPath('data.members_count', 1)
            ->assertJsonPath('data.channel', 'presence-room.'.$response->json('data.id'));

        $this->assertDatabaseHas('room_user', ['room_id' => $response->json('data.id'), 'user_id' => $user->id]);
    }

    public function test_create_room_validates_name(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/rooms', ['name' => str_repeat('a', 81)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_list_rooms_with_membership_flag_and_mine_filter(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $mine = Room::factory()->withMembers($user)->create();
        Room::factory()->withMembers()->create();

        $this->getJson('/api/v1/rooms')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data', 'meta' => ['next_cursor'], 'links']);

        $this->getJson('/api/v1/rooms?mine=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.is_member', true);
    }

    public function test_user_can_join_and_leave_room_idempotently(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $room = Room::factory()->withMembers()->create();

        $this->postJson("/api/v1/rooms/{$room->id}/join")->assertNoContent();
        $this->postJson("/api/v1/rooms/{$room->id}/join")->assertNoContent();
        $this->assertSame(2, $room->members()->count());

        $this->postJson("/api/v1/rooms/{$room->id}/leave")->assertNoContent();
        $this->assertDatabaseMissing('room_user', ['room_id' => $room->id, 'user_id' => $user->id]);
    }

    public function test_members_list_only_for_members(): void
    {
        $member = User::factory()->create();
        $room = Room::factory()->withMembers($member)->create();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/rooms/{$room->id}/members")->assertForbidden();

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/rooms/{$room->id}/members")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'joined_at']]]);
    }

    public function test_unknown_room_returns_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/rooms/999999/join')->assertNotFound();
    }
}
