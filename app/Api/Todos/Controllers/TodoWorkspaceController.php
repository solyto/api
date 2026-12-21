<?php

namespace App\Api\Todos\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Todos\Models\TodoWorkspace;
use App\Api\Todos\Requests\StoreTodoWorkspaceRequest;
use App\Api\Todos\Requests\UpdateTodoWorkspaceRequest;
use App\Api\Todos\Resources\TodoWorkspaceResource;
use App\Api\Todos\Services\TodoWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TodoWorkspaceController
{
    use HandlesApiAuth;

    public function __construct(private readonly TodoWorkspaceService $todoWorkspaceService) {}

    /**
     * @OA\Get(
     *     path="/todos/workspaces",
     *     operationId="todoWorkspaceIndex",
     *     summary="List todo workspaces",
     *     description="Returns all of the user's todo workspaces with their categories. A workspace is a named group of todo categories (e.g. Work, Private) that the app shows together.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Workspaces retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/TodoWorkspace"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TodoWorkspaceResource::collection($this->todoWorkspaceService->list($request->user())),
            'Workspaces retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/todos/workspaces/{workspace}",
     *     operationId="todoWorkspaceShow",
     *     summary="Get a todo workspace",
     *     description="Returns one workspace with its categories; it does not list todos.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="workspace",
     *         in="path",
     *         description="A workspace id from todoWorkspaceIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Workspace retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoWorkspace")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, TodoWorkspace $workspace): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $workspace), 403);

        $workspace = $this->todoWorkspaceService->find($workspace);

        return ApiResponse::success(new TodoWorkspaceResource($workspace), 'Workspace retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/todos/workspaces",
     *     operationId="todoWorkspaceStore",
     *     summary="Create a todo workspace",
     *     description="Creates a workspace, optionally with categories in it.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", type="string", maxLength=50, description="The workspace's name."),
     *             @OA\Property(property="categories", type="array", @OA\Items(type="integer"), description="Category ids from todoCategoryIndex to put in the workspace.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Workspace created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoWorkspace")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTodoWorkspaceRequest $request): JsonResponse
    {
        $workspace = $this->todoWorkspaceService->create($request->user(), $request->validated());

        return ApiResponse::success(new TodoWorkspaceResource($workspace), 'Workspace created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/todos/workspaces/{workspace}",
     *     operationId="todoWorkspaceUpdate",
     *     summary="Update a todo workspace",
     *     description="Changes a workspace's title or is_hideable; only the fields sent change. Categories are changed with todoWorkspaceAttachCategories and todoWorkspaceDetachCategories.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="workspace",
     *         in="path",
     *         description="A workspace id from todoWorkspaceIndex.",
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
     *             @OA\Property(property="title", type="string", maxLength=50, description="The workspace's name."),
     *             @OA\Property(property="is_hideable", type="boolean", description="Display flag for the app: whether the workspace can be hidden. It does not change what the API returns.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Workspace updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoWorkspace")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTodoWorkspaceRequest $request, TodoWorkspace $workspace): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $workspace), 403);

        $workspace = $this->todoWorkspaceService->update($workspace, $request->validated());

        return ApiResponse::success(new TodoWorkspaceResource($workspace), 'Workspace updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/todos/workspaces/{workspace}",
     *     operationId="todoWorkspaceDestroy",
     *     summary="Delete a todo workspace",
     *     description="Deletes a workspace. Its categories and their todos are kept.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="workspace",
     *         in="path",
     *         description="A workspace id from todoWorkspaceIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Workspace deleted successfully",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, TodoWorkspace $workspace): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $workspace), 403);

        $this->todoWorkspaceService->destroy($workspace);

        return ApiResponse::success(null, 'Workspace deleted successfully.');
    }

    /**
     * @OA\Post(
     *     path="/todos/workspaces/{workspace}/categories/attach",
     *     operationId="todoWorkspaceAttachCategories",
     *     summary="Add categories to a todo workspace",
     *     description="Adds categories to a workspace and keeps the ones already in it. A category can be in several workspaces.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="workspace",
     *         in="path",
     *         description="A workspace id from todoWorkspaceIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"categories"},
     *
     *             @OA\Property(
     *                 property="categories",
     *                 type="array",
     *
     *                 @OA\Items(type="integer"),
     *                 description="Category ids from todoCategoryIndex to add; ones already in the workspace are skipped."
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Categories attached successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoWorkspace")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function attachCategories(Request $request, TodoWorkspace $workspace): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $workspace), 403);

        $validatedData = $request->validate([
            'categories' => 'required|array',
            'categories.*' => [Rule::exists('todo_categories', 'id')->where('user_id', $request->user()->id)],
        ]);

        $workspace = $this->todoWorkspaceService->attachCategories($workspace, $validatedData['categories']);

        return ApiResponse::success(new TodoWorkspaceResource($workspace), 'Categories attached successfully.');
    }

    /**
     * @OA\Post(
     *     path="/todos/workspaces/{workspace}/categories/detach",
     *     operationId="todoWorkspaceDetachCategories",
     *     summary="Remove categories from a todo workspace",
     *     description="Takes categories out of a workspace; the categories and their todos are kept.",
     *     tags={"Todos"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="workspace",
     *         in="path",
     *         description="A workspace id from todoWorkspaceIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"categories"},
     *
     *             @OA\Property(
     *                 property="categories",
     *                 type="array",
     *
     *                 @OA\Items(type="integer"),
     *                 description="Category ids from the workspace's categories to remove."
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Categories detached successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TodoWorkspace")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function detachCategories(Request $request, TodoWorkspace $workspace): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $workspace), 403);

        $validatedData = $request->validate([
            'categories' => 'required|array',
            'categories.*' => [Rule::exists('todo_categories', 'id')->where('user_id', $request->user()->id)],
        ]);

        $workspace = $this->todoWorkspaceService->detachCategories($workspace, $validatedData['categories']);

        return ApiResponse::success(new TodoWorkspaceResource($workspace), 'Categories detached successfully.');
    }
}
