<?php

namespace App\Api\Users\Resources;

use App\Api\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="Friend",
 *
 *     @OA\Property(property="id", type="string", format="uuid", description="The friend's user id"),
 *     @OA\Property(property="name", type="string"),
 *     @OA\Property(property="profile_image_path", type="string", format="uri", nullable=true)
 * )
 *
 * @mixin User
 */
class FriendResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'profile_image_path' => $this->profile?->profile_image_path,
        ];
    }
}
