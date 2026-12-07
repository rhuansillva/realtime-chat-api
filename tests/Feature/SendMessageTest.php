<?php

namespace Tests\Feature;

use App\Jobs\BroadcastMessageJob;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SendMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->user = User::factory()->create();
        $this->room = Room::factory()->withMembers($this->user)->create();
        Sanctum::actingAs($this->user);
    }

    public function test_member_sends_message_and_broadcast_job_is_queued(): void
    {
        $clientId = (string) Str::uuid();

        $this->postJson($this->url(), ['body' => 'Olá!', 'client_message_id' => $clientId])
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'false')
            ->assertJsonPath('data.body', 'Olá!')
            ->assertJsonPath('data.client_message_id', $clientId)
            ->assertJsonPath('data.user.id', $this->user->id);

        $this->assertDatabaseHas('messages', ['room_id' => $this->room->id, 'client_message_id' => $clientId]);

        Queue::assertPushedOn('broadcasts', BroadcastMessageJob::class, function (BroadcastMessageJob $job) {
            return $job->roomId === $this->room->id
                && $job->message['body'] === 'Olá!'
                && is_string($job->message['created_at']);
        });
    }

    public function test_resending_same_client_message_id_is_idempotent(): void
    {
        $payload = ['body' => 'uma vez só', 'client_message_id' => (string) Str::uuid()];

        $first = $this->postJson($this->url(), $payload)->assertCreated();
        $second = $this->postJson($this->url(), $payload)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('messages', 1);
        Queue::assertPushed(BroadcastMessageJob::class, 1);
    }

    public function test_same_client_message_id_in_another_room_conflicts(): void
    {
        $other = Room::factory()->withMembers($this->user)->create();
        $clientId = (string) Str::uuid();

        $this->postJson($this->url(), ['body' => 'a', 'client_message_id' => $clientId])->assertCreated();
        $this->postJson("/api/v1/rooms/{$other->id}/messages", ['body' => 'b', 'client_message_id' => $clientId])
            ->assertStatus(409);
    }

    public function test_different_users_may_reuse_the_same_client_message_id(): void
    {
        $clientId = (string) Str::uuid();
        $this->postJson($this->url(), ['body' => 'a', 'client_message_id' => $clientId])->assertCreated();

        $other = User::factory()->create();
        $this->room->members()->attach($other);
        Sanctum::actingAs($other);

        $this->postJson($this->url(), ['body' => 'b', 'client_message_id' => $clientId])->assertCreated();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_non_member_cannot_send(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson($this->url(), ['body' => 'x', 'client_message_id' => (string) Str::uuid()])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_payload_is_validated(): void
    {
        $this->postJson($this->url(), ['body' => '', 'client_message_id' => 'not-a-uuid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body', 'client_message_id']);
    }

    public function test_sending_is_rate_limited_per_user_and_room(): void
    {
        config(['chat.messages_per_minute' => 2]);

        $send = fn (string $url) => $this->postJson($url, ['body' => 'spam', 'client_message_id' => (string) Str::uuid()]);

        $send($this->url())->assertCreated();
        $send($this->url())->assertCreated();
        $send($this->url())->assertTooManyRequests()->assertHeader('Retry-After');

        $other = Room::factory()->withMembers($this->user)->create();
        $send("/api/v1/rooms/{$other->id}/messages")->assertCreated();
    }

    private function url(): string
    {
        return "/api/v1/rooms/{$this->room->id}/messages";
    }
}
