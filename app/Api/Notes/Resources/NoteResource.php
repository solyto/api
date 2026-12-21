<?php

namespace App\Api\Notes\Resources;

use App\Api\Notes\Models\Note;
use App\Api\Tags\Resources\TagResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="Note",
 *
 *     @OA\Property(property="id", type="string", format="uuid"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="content", type="string", nullable=true, description="The body as HTML from the app's editor; notes imported from Markdown files keep their Markdown"),
 *     @OA\Property(property="category_id", type="integer", nullable=true, description="The note category, null when uncategorised"),
 *     @OA\Property(property="tags", type="array", @OA\Items(ref="#/components/schemas/Tag"), nullable=true, description="Left out by noteNewest, noteRecent and noteShow"),
 *     @OA\Property(property="is_favorite", type="boolean"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 *
 * @mixin Note
 */
class NoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'category_id' => $this->category_id,
            'tags' => $this->whenLoaded('tags', fn () => TagResource::collection($this->tags)
            ),
            'is_favorite' => $this->is_favorite,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
