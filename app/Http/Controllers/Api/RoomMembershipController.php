<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Room;
use App\Services\RoomService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RoomMembershipController extends Controller
{
    public function __construct(private readonly RoomService $rooms) {}

    public function join(Request $request, Room $room): Response
    {
        $this->rooms->join($room, $request->user());

        return response()->noContent();
    }

    public function leave(Request $request, Room $room): Response
    {
        $this->rooms->leave($room, $request->user());

        return response()->noContent();
    }

    public function members(Room $room): AnonymousResourceCollection
    {
        Gate::authorize('view', $room);

        return UserResource::collection($this->rooms->members($room));
    }
}
