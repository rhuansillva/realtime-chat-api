<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Room */
class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'owner_id' => $this->owner_id,
            'members_count' => $this->whenCounted('members'),
            'is_member' => $this->when(isset($this->is_member), fn () => (bool) $this->is_member),
            'channel' => 'presence-room.'.$this->id,
            'created_at' => $this->created_at,
        ];
    }
}
