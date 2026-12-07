<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Room\IndexRoomRequest;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Services\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoomController extends Controller
{
    public function __construct(private readonly RoomService $rooms) {}

    public function index(IndexRoomRequest $request): AnonymousResourceCollection
    {
        return RoomResource::collection($this->rooms->list(
            $request->user(),
            $request->boolean('mine'),
            $request->integer('per_page', 20),
        ));
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        $room = $this->rooms->create(
            $request->user(),
            $request->string('name')->toString(),
            $request->input('description'),
        );

        return (new RoomResource($room->loadCount('members')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Room $room): RoomResource
    {
        return new RoomResource($room->loadCount('members'));
    }
}
