<?php

namespace App\Api\Todos\Resources;

use App\Api\Tags\Resources\TagResource;
use App\Api\Todos\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="Todo",
 *
 *     @OA\Property(property="id", type="string", format="uuid"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="description", type="string", nullable=true),
 *     @OA\Property(property="link", type="string", nullable=true),
 *     @OA\Property(property="priority", type="string", enum={"low","medium","high"}),
 *     @OA\Property(property="due_at", type="string", format="date-time", nullable=true, description="Due date at midnight UTC; todos have no due time"),
 *     @OA\Property(property="is_completed", type="boolean", description="Whether the todo is done; status is a separate workflow state"),
 *     @OA\Property(property="status", type="string", enum={"backlog","pending","in-progress","waiting","almost-done"}, nullable=true),
 *     @OA\Property(property="effort", type="string", enum={"low","medium","high"}, nullable=true),
 *     @OA\Property(property="progress", type="integer", nullable=true, description="Progress in percent, 0-100"),
 *     @OA\Property(property="category", ref="#/components/schemas/TodoCategory", nullable=true, description="Only in todoIndex, todoShow and write responses"),
 *     @OA\Property(property="tags", type="array", @OA\Items(ref="#/components/schemas/Tag"), nullable=true, description="Only in todoIndex, todoShow and write responses"),
 *     @OA\Property(property="subtasks", type="array", @OA\Items(ref="#/components/schemas/TodoSubtask"), nullable=true, description="Only in todoIndex, todoShow and write responses"),
 *     @OA\Property(property="recurrence_frequency", type="string", enum={"daily","weekly","monthly","yearly"}, nullable=true),
 *     @OA\Property(property="recurrence_interval", type="integer", nullable=true, description="Repeats every N days/weeks/months/years"),
 *     @OA\Property(property="recurrence_ends_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="parent_task_id", type="string", format="uuid", nullable=true, description="For a repetition of a recurring todo: the id of the first todo in the series"),
 *     @OA\Property(property="auto_generated", type="boolean", description="Whether the todo was created as the next repetition of a recurring todo"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time"),
 *     @OA\Property(property="completed_at", type="string", format="date-time", nullable=true)
 * )
 *
 * @mixin Todo
 */
class TodoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'link' => $this->link,
            'priority' => $this->priority,
            'due_at' => $this->due_at,
            'is_completed' => $this->is_completed,
            'status' => $this->status,
            'effort' => $this->effort,
            'progress' => $this->progress,
            'category' => $this->whenLoaded('category', fn () => new TodoCategoryResource($this->category)),
            'tags' => $this->whenLoaded('tags', fn () => TagResource::collection($this->tags)),
            'subtasks' => $this->whenLoaded('subtasks', fn () => TodoSubtaskResource::collection($this->subtasks)),
            'recurrence_frequency' => $this->recurrence_frequency,
            'recurrence_interval' => $this->recurrence_interval,
            'recurrence_ends_at' => $this->recurrence_ends_at,
            'parent_task_id' => $this->parent_task_id,
            'auto_generated' => $this->auto_generated,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'completed_at' => $this->completed_at,
        ];
    }
}
