<?php

namespace App\Api\Feeds\Resources;

use App\Api\Feeds\Models\FeedSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="FeedSubscription",
 *
 *     @OA\Property(property="id", type="string", format="uuid", description="The subscription id, used as feedSubscription"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="url", type="string", format="uri"),
 *     @OA\Property(property="feed_id", type="string", format="uuid", description="The feed, used as feed_id in feedItemIndex"),
 *     @OA\Property(property="whitelist", type="string", nullable=true, description="Comma-separated keywords; only matching items are shown"),
 *     @OA\Property(property="blacklist", type="string", nullable=true, description="Comma-separated keywords; matching items are hidden"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 *
 * @mixin FeedSubscription
 */
class FeedSubscriptionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->whenLoaded('feed', fn ($feed) => $feed->url),
            'feed_id' => $this->feed_id,
            'whitelist' => $this->whitelist,
            'blacklist' => $this->blacklist,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
