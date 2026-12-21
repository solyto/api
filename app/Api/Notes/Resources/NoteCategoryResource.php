<?php

namespace App\Api\Notes\Resources;

use App\Api\Notes\Models\NoteCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="NoteCategory",
 *
 *     @OA\Property(property="id", type="integer"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="parent_id", type="integer", nullable=true, description="The parent category, null at the top level"),
 *     @OA\Property(property="sort_order", type="integer", description="Position among its siblings"),
 *     @OA\Property(property="is_system", type="boolean", description="true for the journal, which cannot be renamed or deleted"),
 *     @OA\Property(property="is_hidden", type="boolean", description="Hidden by the user; its subcategories and notes are hidden too"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time"),
 *     @OA\Property(property="children", type="array", @OA\Items(ref="#/components/schemas/NoteCategory"), nullable=true, description="Subcategories, only in the tree lists")
 * )
 *
 * @mixin NoteCategory
 */
class NoteCategoryResource extends JsonResource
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
            'parent_id' => $this->parent_id,
            'sort_order' => $this->sort_order,
            'is_system' => $this->is_system,
            'is_hidden' => $this->is_hidden,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'children' => NoteCategoryResource::collection($this->whenLoaded('descendants')),
        ];
    }
}
