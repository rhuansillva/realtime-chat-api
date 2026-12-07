<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Message\IndexMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Room;
use App\Services\MessageService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function __construct(private readonly MessageService $messages) {}

    public function index(IndexMessageRequest $request, Room $room): AnonymousResourceCollection
    {
        Gate::authorize('view', $room);

        $page = $this->messages->history(
            $room,
            $request->filled('before') ? $request->integer('before') : null,
            $request->integer('limit', 50),
        );

        return MessageResource::collection($page['items'])->additional([
            'meta' => [
                'next_before' => $page['next_before'],
                'has_more' => $page['has_more'],
            ],
        ]);
    }
}
