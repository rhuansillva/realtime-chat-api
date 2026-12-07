<?php

namespace App\Repositories\Contracts;

use App\Models\Room;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

interface RoomRepository
{
    public function create(array $attributes): Room;

    public function paginate(User $viewer, bool $onlyMemberOf, int $perPage): CursorPaginator;

    public function addMember(Room $room, User $user): void;

    public function removeMember(Room $room, User $user): void;

    public function isMember(Room $room, User $user): bool;

    /** @return Collection<int, User> */
    public function members(Room $room): Collection;
}
