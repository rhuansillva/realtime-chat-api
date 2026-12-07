<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;
use App\Repositories\Contracts\RoomRepository;

class RoomPolicy
{
    public function __construct(private readonly RoomRepository $rooms) {}

    public function view(User $user, Room $room): bool
    {
        return $this->rooms->isMember($room, $user);
    }

    public function sendMessage(User $user, Room $room): bool
    {
        return $this->rooms->isMember($room, $user);
    }
}
