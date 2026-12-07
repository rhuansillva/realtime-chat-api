<?php

namespace App\Repositories\Contracts;

use App\Models\Message;
use App\Models\Room;
use Illuminate\Support\Collection;

interface MessageRepository
{
    public function create(array $attributes): Message;

    public function findByClientMessageId(int $userId, string $clientMessageId): ?Message;

    /**
     * @return Collection<int, Message>
     */
    public function history(Room $room, ?int $before, int $limit): Collection;
}
