<?php

namespace App\Jobs;

use App\Events\MessageSent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class BroadcastMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(
        public readonly int $roomId,
        public readonly array $message,
    ) {
        $this->onQueue(config('chat.broadcast_queue'));
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [1, 5, 15, 30];
    }

    public function handle(): void
    {
        broadcast(new MessageSent($this->roomId, $this->message));
    }

    public function failed(Throwable $e): void
    {
        Log::error('Broadcast de mensagem falhou definitivamente', [
            'room_id' => $this->roomId,
            'message_id' => $this->message['id'] ?? null,
            'error' => $e->getMessage(),
        ]);
    }
}
