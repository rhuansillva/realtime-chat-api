<?php

namespace App\Services;

use App\Models\Room;
use App\Models\User;
use App\Repositories\Contracts\RoomRepository;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomService
{
    public function __construct(private readonly RoomRepository $rooms) {}

    public function create(User $owner, string $name, ?string $description): Room
    {
        return DB::transaction(function () use ($owner, $name, $description) {
            $room = $this->rooms->create([
                'name' => $name,
                'description' => $description,
                'owner_id' => $owner->id,
            ]);

            $this->rooms->addMember($room, $owner);

            return $room;
        });
    }

    public function list(User $viewer, bool $onlyMine, int $perPage): CursorPaginator
    {
        return $this->rooms->paginate($viewer, $onlyMine, $perPage);
    }

    public function join(Room $room, User $user): void
    {
        $this->rooms->addMember($room, $user);
    }

    public function leave(Room $room, User $user): void
    {
        $this->rooms->removeMember($room, $user);
    }

    public function isMember(Room $room, User $user): bool
    {
        return $this->rooms->isMember($room, $user);
    }

    /** @return Collection<int, User> */
    public function members(Room $room): Collection
    {
        return $this->rooms->members($room);
    }
}
