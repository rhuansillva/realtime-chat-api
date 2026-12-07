<?php

namespace App\Services;

use App\Models\Room;
use App\Repositories\Contracts\MessageRepository;
use Illuminate\Support\Collection;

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
}
