<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_is_authorized_on_room_presence_channel(): void
    {
        $user = User::factory()->create(['name' => 'Dani']);
        $room = Room::factory()->withMembers($user)->create();

        $response = $this->withToken($user->createToken('ws')->plainTextToken)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "presence-room.{$room->id}",
            ]);

        $response->assertOk()->assertJsonStructure(['auth', 'channel_data']);
        $this->assertStringStartsWith('test-key:', $response->json('auth'));

        $channelData = json_decode($response->json('channel_data'), true);
        $this->assertSame((string) $user->id, (string) $channelData['user_id']);
        $this->assertSame(['id' => $user->id, 'name' => 'Dani'], $channelData['user_info']);
    }

    public function test_non_member_is_forbidden(): void
    {
        $room = Room::factory()->withMembers()->create();
        $outsider = User::factory()->create();

        $this->withToken($outsider->createToken('ws')->plainTextToken)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "presence-room.{$room->id}",
            ])->assertForbidden();
    }

    public function test_user_who_left_room_loses_access(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->withMembers($user)->create();
        $token = $user->createToken('ws')->plainTextToken;

        $this->withToken($token)->postJson("/api/v1/rooms/{$room->id}/leave")->assertNoContent();

        $this->withToken($token)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "presence-room.{$room->id}",
        ])->assertForbidden();
    }

    public function test_guest_cannot_authorize_channels(): void
    {
        $room = Room::factory()->create();

        $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "presence-room.{$room->id}",
        ])->assertUnauthorized();
    }
}
