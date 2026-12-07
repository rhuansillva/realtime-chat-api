<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyConflict;
use App\Http\Resources\MessageResource;
use App\Jobs\BroadcastMessageJob;
use App\Models\Message;
use App\Models\Room;
use App\Models\User;
use App\Repositories\Contracts\MessageRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MessageService
{
    public const MAX_PAGE_SIZE = 100;

    public function __construct(private readonly MessageRepository $messages) {}

    /**
     * @return array{items: Collection, next_before: ?int, has_more: bool}
     */
    public function history(Room $room, ?int $before, int $limit): array
    {
        $limit = max(1, min($limit, self::MAX_PAGE_SIZE));

        $items = $this->messages->history($room, $before, $limit + 1);
        $hasMore = $items->count() > $limit;
        $items = $items->take($limit)->values();

        return [
            'items' => $items,
            'next_before' => $hasMore ? $items->last()->id : null,
            'has_more' => $hasMore,
        ];
    }

    /**
     * @return array{message: Message, created: bool}
     */
    public function send(Room $room, User $author, string $body, string $clientMessageId): array
    {
        $existing = $this->messages->findByClientMessageId($author->id, $clientMessageId);
        if ($existing) {
            return ['message' => $this->ensureSameRoom($existing, $room), 'created' => false];
        }

        try {
            $message = DB::transaction(function () use ($room, $author, $body, $clientMessageId) {
                $message = $this->messages->create([
                    'room_id' => $room->id,
                    'user_id' => $author->id,
                    'body' => $body,
                    'client_message_id' => $clientMessageId,
                ]);
                $message->setRelation('user', $author);

                $payload = json_decode((new MessageResource($message))->toJson(), true);
                BroadcastMessageJob::dispatch($room->id, $payload);

                return $message;
            });
        } catch (UniqueConstraintViolationException) {
            $existing = $this->messages->findByClientMessageId($author->id, $clientMessageId);

            return ['message' => $this->ensureSameRoom($existing, $room), 'created' => false];
        }

        return ['message' => $message, 'created' => true];
    }

    private function ensureSameRoom(Message $message, Room $room): Message
    {
        if ($message->room_id !== $room->id) {
            throw new IdempotencyKeyConflict;
        }

        return $message->load('user:id,name');
    }
}
