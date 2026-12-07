<?php

namespace App\Repositories\Eloquent;

use App\Models\Message;
use App\Models\Room;
use App\Repositories\Contracts\MessageRepository;
use Illuminate\Support\Collection;

class EloquentMessageRepository implements MessageRepository
{
    public function create(array $attributes): Message
    {
        return Message::create($attributes);
    }

    public function findByClientMessageId(int $userId, string $clientMessageId): ?Message
    {
        return Message::query()
            ->useWritePdo()
            ->where('user_id', $userId)
            ->where('client_message_id', $clientMessageId)
            ->first();
    }

    public function history(Room $room, ?int $before, int $limit): Collection
    {
        return $room->messages()
            ->with('user:id,name')
            ->when($before !== null, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
