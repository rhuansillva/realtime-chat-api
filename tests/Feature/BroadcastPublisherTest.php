<?php

namespace Tests\Feature;

use App\Jobs\BroadcastMessageJob;
use App\Models\Room;
use App\Models\User;
use App\Services\BroadcastPublisher;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PhpAmqpLib\Exception\AMQPConnectionClosedException;
use Tests\TestCase;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

class BroadcastPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_retries_with_a_fresh_queue_connection_after_broker_failure(): void
    {
        $managerBefore = $this->app->make('queue');

        $bus = Mockery::mock(Dispatcher::class);
        $bus->shouldReceive('dispatch')
            ->once()
            ->with(Mockery::type(BroadcastMessageJob::class))
            ->andThrow(new AMQPConnectionClosedException('nó caiu'));
        $bus->shouldReceive('dispatch')->once()->andReturnNull();
        $this->app->instance(Dispatcher::class, $bus);

        $published = $this->app->make(BroadcastPublisher::class)->publish(1, ['id' => 10]);

        $this->assertTrue($published);

        $managerAfter = $this->app->make('queue');
        $this->assertNotSame($managerBefore, $managerAfter);
        $this->assertInstanceOf(RabbitMQQueue::class, $managerAfter->connection('rabbitmq'));
    }

    public function test_message_is_still_accepted_when_broker_is_unavailable(): void
    {
        $bus = Mockery::mock(Dispatcher::class);
        $bus->shouldReceive('dispatch')
            ->times(BroadcastPublisher::MAX_ATTEMPTS)
            ->andThrow(new AMQPConnectionClosedException('cluster indisponível'));
        $this->app->instance(Dispatcher::class, $bus);

        $user = User::factory()->create();
        $room = Room::factory()->withMembers($user)->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/rooms/{$room->id}/messages", [
            'body' => 'persistida mesmo sem fila',
            'client_message_id' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertDatabaseHas('messages', ['body' => 'persistida mesmo sem fila']);
    }

    public function test_publishes_after_commit_only_once_per_new_message(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $room = Room::factory()->withMembers($user)->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/rooms/{$room->id}/messages", [
            'body' => 'oi',
            'client_message_id' => (string) Str::uuid(),
        ])->assertCreated();

        Queue::assertPushed(BroadcastMessageJob::class, 1);
    }
}
