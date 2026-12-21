<?php

namespace App\Api\Todos\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Todos\Models\Todo;
use App\Api\Todos\Models\TodoSubtask;
use App\Api\Todos\Requests\StoreTodoRequest;
use App\Api\Todos\Requests\UpdateTodoRequest;
use App\Api\Todos\Resources\TodoResource;
use App\Api\Todos\Resources\TodoSubtaskResource;
use App\Api\Todos\Services\TodoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TodoController
{
    use HandlesApiAuth;

    public function __construct(private readonly TodoService $todoService) {}

    /**
     * @OA\Get(
     *     path="/todos",
     *     operationId="todoIndex",
     *     summary="List open todos",
     *     description="Returns all of the user's open todos with category, tags and subtasks, in no particular order. Completed todos are left out, except ones changed in the last 5 minutes; use todoListDueDate to see completed todos that have a due date.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Todos retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Todo"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TodoResource::collection($this->todoService->list($request->user())),
            'Todos retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/todos/due-date",
     *     operationId="todoListDueDate",
     *     summary="List todos with a recent or upcoming due date",
     *     description="Returns every todo, open or completed, due 30 days ago or later (no upper limit), for a calendar view. Category, tags and subtasks are not included, and todos without a due date are left out; use todoIndex for those.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Todos retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Todo"))
     *         )
     *     )
     * )
     */
    public function listDueDate(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TodoResource::collection($this->todoService->listDueDate($request->user())),
            'Todos retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/todos/{todo}",
     *     operationId="todoShow",
     *     summary="Get a todo",
     *     description="Returns one todo with its category, tags and subtasks.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="A todo id from todoIndex or todoListDueDate.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Todo retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Todo")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Todo not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, Todo $todo): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);

        $todo = $this->todoService->find($todo);

        return ApiResponse::success(new TodoResource($todo), 'Todo retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/todos",
     *     operationId="todoStore",
     *     summary="Create a todo",
     *     description="Creates an open todo. The title is parsed for shortcuts, which are removed from it: #name adds that tag, /name sets that category (both are created when missing), due:today|tomorrow|YYYY-MM-DD|DD.MM.YYYY sets the due date, repeat:daily|weekly|monthly|yearly makes it recurring (only with a due date), link:URL sets the link.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", type="string", maxLength=255, description="What to do; may contain the shortcuts listed in the operation description."),
     *             @OA\Property(property="description", type="string", maxLength=1000, nullable=true, description="Longer free-text notes."),
     *             @OA\Property(property="link", type="string", maxLength=2048, nullable=true, description="A URL related to the todo."),
     *             @OA\Property(property="priority", type="string", enum={"low","medium","high"}, default="medium", description="Priority."),
     *             @OA\Property(property="due_at", type="string", nullable=true, example="2026-12-24", description="Due date: YYYY-MM-DD, DD.MM.YYYY, today or tomorrow. Dates only, no time."),
     *             @OA\Property(property="status", type="string", enum={"backlog","pending","in-progress","waiting","almost-done"}, default="pending", description="Workflow status; completion is is_completed, not a status."),
     *             @OA\Property(property="progress", type="integer", minimum=0, maximum=100, nullable=true, default=0, description="Progress in percent."),
     *             @OA\Property(property="effort", type="string", enum={"low","medium","high"}, nullable=true, description="Estimated effort."),
     *             @OA\Property(property="category_id", type="integer", nullable=true, description="A category id from todoCategoryIndex. Overrides a /name shortcut in the title."),
     *             @OA\Property(property="tags", type="array", @OA\Items(type="integer"), nullable=true, description="Tag ids from tagIndex; tags from #name shortcuts are added to these."),
     *             @OA\Property(property="recurrence_frequency", type="string", enum={"daily","weekly","monthly","yearly"}, nullable=true, description="Repeat the todo: when it is completed, the next one is created with the next due date. Ignored without due_at."),
     *             @OA\Property(property="recurrence_interval", type="integer", minimum=1, maximum=365, default=1, description="Repeat every N days/weeks/months/years."),
     *             @OA\Property(property="recurrence_ends_at", type="string", nullable=true, example="2027-06-30", description="Last date a repetition may be due on (YYYY-MM-DD). Ignored without due_at.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Todo created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Todo")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTodoRequest $request): JsonResponse
    {
        $data = $this->todoService->parse($request->user(), $request->validated());
        $todo = $this->todoService->create($request->user(), $data);

        return ApiResponse::success(new TodoResource($todo), 'Todo created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/todos/{todo}",
     *     operationId="todoUpdate",
     *     summary="Update or complete a todo",
     *     description="Changes only the fields sent. Send is_completed=true to complete a todo; completing a recurring todo creates its next occurrence. The title is stored as sent (no shortcut parsing), and tags replaces all of the todo's tags.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="A todo id from todoIndex or todoListDueDate.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", type="string", maxLength=255, description="What to do."),
     *             @OA\Property(property="description", type="string", maxLength=1000, nullable=true, description="Longer free-text notes; empty clears them."),
     *             @OA\Property(property="link", type="string", maxLength=2048, nullable=true, description="A URL related to the todo; empty clears it."),
     *             @OA\Property(property="priority", type="string", enum={"low","medium","high"}, description="Priority."),
     *             @OA\Property(property="due_at", type="string", nullable=true, example="2026-12-24", description="Due date: YYYY-MM-DD, DD.MM.YYYY, today or tomorrow; null removes it."),
     *             @OA\Property(property="status", type="string", enum={"backlog","pending","in-progress","waiting","almost-done"}, description="Workflow status."),
     *             @OA\Property(property="progress", type="integer", minimum=0, maximum=100, nullable=true, description="Progress in percent."),
     *             @OA\Property(property="effort", type="string", enum={"low","medium","high"}, nullable=true, description="Estimated effort."),
     *             @OA\Property(property="is_completed", type="boolean", description="true completes the todo, false reopens it."),
     *             @OA\Property(property="category_id", type="integer", nullable=true, description="A category id from todoCategoryIndex; null removes the category."),
     *             @OA\Property(property="tags", type="array", @OA\Items(type="integer"), nullable=true, description="Tag ids from tagIndex. Replaces all of the todo's tags; an empty array or null removes them."),
     *             @OA\Property(property="recurrence_frequency", type="string", enum={"daily","weekly","monthly","yearly"}, nullable=true, description="Repeat the todo when it is completed; null stops repeating."),
     *             @OA\Property(property="recurrence_interval", type="integer", minimum=1, maximum=365, description="Repeat every N days/weeks/months/years."),
     *             @OA\Property(property="recurrence_ends_at", type="string", nullable=true, example="2027-06-30", description="Last date a repetition may be due on (YYYY-MM-DD).")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Todo updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Todo")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTodoRequest $request, Todo $todo): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);

        $todo = $this->todoService->update($todo, $request->validated());

        return ApiResponse::success(new TodoResource($todo), 'Todo updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/todos/{todo}",
     *     operationId="todoDestroy",
     *     summary="Delete a todo",
     *     description="Deletes a todo and its subtasks permanently. To mark a todo as done, use todoUpdate with is_completed=true instead.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="A todo id from todoIndex or todoListDueDate.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Todo deleted successfully",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, Todo $todo): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);

        $this->todoService->destroy($todo);

        return ApiResponse::success(null, 'Todo deleted successfully.');
    }

    /**
     * @OA\Post(
     *     path="/todos/{todo}/subtasks",
     *     operationId="todoAddSubtask",
     *     summary="Add a subtask to a todo",
     *     description="Adds an open checklist item to a todo.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="A todo id from todoIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", type="string", description="The subtask's text.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Subtask added successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoSubtask")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function addSubtask(Request $request, Todo $todo): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);

        $validatedData = $request->validate(['title' => 'required|string']);

        $subtask = $this->todoService->addSubtask($todo, $validatedData['title']);

        return ApiResponse::success(new TodoSubtaskResource($subtask), 'Subtask added successfully.');
    }

    /**
     * @OA\Put(
     *     path="/todos/{todo}/subtasks/{subtask}",
     *     operationId="todoUpdateSubtask",
     *     summary="Rename or check off a subtask",
     *     description="Changes a subtask's title or completion; only the fields sent change. Completing every subtask does not complete the todo.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="The id of the todo the subtask belongs to, from todoIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="subtask",
     *         in="path",
     *         description="A subtask id from the todo's subtasks (todoShow or todoIndex).",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", type="string", description="The subtask's text."),
     *             @OA\Property(property="is_completed", type="boolean", description="true checks the subtask off, false reopens it.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Subtask updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoSubtask")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateSubtask(Request $request, Todo $todo, TodoSubtask $subtask): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);
        abort_unless($subtask->todo_id === $todo->id, 403);

        $validatedData = $request->validate([
            'title' => 'sometimes|string',
            'is_completed' => 'sometimes|boolean',
        ]);

        $subtask = $this->todoService->updateSubtask($subtask, $validatedData);

        return ApiResponse::success(new TodoSubtaskResource($subtask), 'Subtask updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/todos/{todo}/subtasks/{subtask}",
     *     operationId="todoDestroySubtask",
     *     summary="Delete a subtask",
     *     description="Removes a checklist item from a todo permanently.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="todo",
     *         in="path",
     *         description="The id of the todo the subtask belongs to, from todoIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="subtask",
     *         in="path",
     *         description="A subtask id from the todo's subtasks (todoShow or todoIndex).",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Subtask deleted successfully",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroySubtask(Request $request, Todo $todo, TodoSubtask $subtask): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $todo), 403);
        abort_unless($subtask->todo_id === $todo->id, 403);

        $this->todoService->destroySubtask($subtask);

        return ApiResponse::success(null, 'Subtask deleted successfully.');
    }
}
