<?php

use App\Models\Room;
use App\Models\User;
use App\Services\RoomService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('room.{room}', function (User $user, Room $room) {
    if (! app(RoomService::class)->isMember($room, $user)) {
        return false;
    }

    return ['id' => $user->id, 'name' => $user->name];
});
