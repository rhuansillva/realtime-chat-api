<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Jobs\BroadcastMessageJob;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BroadcastMessageJobTest extends TestCase
{
    public function test_job_broadcasts_message_on_room_presence_channel(): void
    {
        Event::fake([MessageSent::class]);

        $job = new BroadcastMessageJob(42, ['id' => 7, 'body' => 'oi']);
        $job->handle();

        Event::assertDispatched(MessageSent::class, function (MessageSent $event) {
            $channel = $event->broadcastOn();

            return $channel instanceof PresenceChannel
                && $channel->name === 'presence-room.42'
                && $event->broadcastAs() === 'message.sent'
                && $event->broadcastWith() === ['id' => 7, 'body' => 'oi'];
        });
    }

    public function test_job_has_retry_policy_and_targets_broadcast_queue(): void
    {
        $job = new BroadcastMessageJob(1, []);

        $this->assertSame('broadcasts', $job->queue);
        $this->assertSame(5, $job->tries);
        $this->assertSame([1, 5, 15, 30], $job->backoff());
        $this->assertTrue($job->afterCommit);
    }
}
