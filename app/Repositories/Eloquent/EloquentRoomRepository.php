<?php

namespace App\Repositories\Eloquent;

use App\Models\Room;
use App\Models\User;
use App\Repositories\Contracts\RoomRepository;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

class EloquentRoomRepository implements RoomRepository
{
    public function create(array $attributes): Room
    {
        return Room::create($attributes);
    }

    public function paginate(User $viewer, bool $onlyMemberOf, int $perPage): CursorPaginator
    {
        return Room::query()
            ->withCount('members')
            ->withExists(['members as is_member' => fn ($q) => $q->whereKey($viewer->id)])
            ->when($onlyMemberOf, fn ($q) => $q->whereHas('members', fn ($m) => $m->whereKey($viewer->id)))
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    public function addMember(Room $room, User $user): void
    {
        $room->members()->syncWithoutDetaching([$user->id]);
    }

    public function removeMember(Room $room, User $user): void
    {
        $room->members()->detach($user->id);
    }

    public function isMember(Room $room, User $user): bool
    {
        return $room->members()
            ->useWritePdo()
            ->whereKey($user->id)
            ->exists();
    }

    public function members(Room $room): Collection
    {
        return $room->members()->orderBy('room_user.joined_at')->get();
    }
}
