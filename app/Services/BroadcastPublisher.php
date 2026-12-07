<?php

namespace App\Services;

use App\Jobs\BroadcastMessageJob;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

class BroadcastPublisher
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly Application $app,
        private readonly Dispatcher $bus,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return bool true se o job foi publicado
     */
    public function publish(int $roomId, array $payload): bool
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                $this->bus->dispatch(new BroadcastMessageJob($roomId, $payload));

                return true;
            } catch (Throwable $e) {
                Log::warning('Falha ao publicar broadcast na fila; reconectando', [
                    'attempt' => $attempt,
                    'room_id' => $roomId,
                    'message_id' => $payload['id'] ?? null,
                    'error' => $e->getMessage(),
                ]);

                $this->resetQueueConnections();
                usleep(100_000 * $attempt);
            }
        }

        Log::error('Broadcast não publicado após todas as tentativas', [
            'room_id' => $roomId,
            'message_id' => $payload['id'] ?? null,
        ]);

        return false;
    }

    private function resetQueueConnections(): void
    {
        $this->app->forgetInstance('queue');
        $this->app->forgetInstance('queue.connection');
        Queue::clearResolvedInstance('queue');
    }
}
