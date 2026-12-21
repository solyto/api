<?php

namespace App\Api\Shortcuts\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Shortcuts\Models\Shortcut;
use App\Api\Shortcuts\Requests\StoreShortcutRequest;
use App\Api\Shortcuts\Requests\UpdateShortcutRequest;
use App\Api\Shortcuts\Resources\ShortcutResource;
use App\Api\Shortcuts\Services\ShortcutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShortcutController
{
    use HandlesApiAuth;

    public function __construct(private readonly ShortcutService $shortcutService) {}

    /**
     * @OA\Get(
     *     path="/shortcuts",
     *     operationId="shortcutIndex",
     *     summary="List shortcuts",
     *     description="Returns the links the user pinned to the start page, in display order.",
     *     tags={"Shortcuts"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Shortcuts retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Shortcut"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            ShortcutResource::collection($this->shortcutService->list($request->user())),
            'Shortcuts retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/shortcuts/{shortcut}",
     *     operationId="shortcutShow",
     *     summary="Get a shortcut",
     *     description="Returns one shortcut.",
     *     tags={"Shortcuts"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="shortcut", description="A shortcut id from shortcutIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Shortcut retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Shortcut")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized"
     *     )
     * )
     */
    public function show(Request $request, Shortcut $shortcut): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $shortcut), 403);

        return ApiResponse::success(new ShortcutResource($shortcut), 'Shortcut retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/shortcuts",
     *     operationId="shortcutStore",
     *     summary="Pin a shortcut",
     *     description="Adds a link to the user's start page. To save a bookmark without pinning it, use libraryLinkStore.",
     *     tags={"Shortcuts"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "url"},
     *
     *             @OA\Property(property="title", description="Label.", type="string", maxLength=255),
     *             @OA\Property(property="url", description="The link.", type="string", maxLength=255),
     *             @OA\Property(property="order", description="Position, lowest first; usually set with shortcutReorder.", type="integer", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Shortcut created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Shortcut")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Validation error"
     *     )
     * )
     */
    public function store(StoreShortcutRequest $request): JsonResponse
    {
        $shortcut = $this->shortcutService->create($request->user(), $request->validated());

        return ApiResponse::success(new ShortcutResource($shortcut), 'Shortcut created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/shortcuts/{shortcut}",
     *     operationId="shortcutUpdate",
     *     summary="Update a shortcut",
     *     description="Changes only the fields sent.",
     *     tags={"Shortcuts"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="shortcut", description="A shortcut id from shortcutIndex.",
     *         in="path",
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
     *             @OA\Property(property="title", description="Label.", type="string", maxLength=255),
     *             @OA\Property(property="url", description="The link.", type="string", maxLength=255),
     *             @OA\Property(property="order", description="Position, lowest first.", type="integer", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Shortcut updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Shortcut")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized"
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error"
     *     )
     * )
     */
    public function update(UpdateShortcutRequest $request, Shortcut $shortcut): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $shortcut), 403);

        $shortcut = $this->shortcutService->update($shortcut, $request->validated());

        return ApiResponse::success(new ShortcutResource($shortcut), 'Shortcut updated successfully.');
    }

    /**
     * @OA\Put(
     *     path="/shortcuts/reorder",
     *     operationId="shortcutReorder",
     *     description="Sets the display order of the shortcuts: the first id comes first.",
     *     summary="Reorder shortcuts",
     *     tags={"Shortcuts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"shortcuts"},
     *
     *             @OA\Property(property="shortcuts", type="array", description="Shortcut IDs in display order", @OA\Items(type="string", format="uuid"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Shortcuts reordered successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function reorder(Request $request): JsonResponse
    {
        $request->validate(['shortcuts' => 'required|array', 'shortcuts.*' => 'string']);

        $this->shortcutService->reorder($request->user(), $request->input('shortcuts'));

        return ApiResponse::success(null, 'Shortcuts reordered successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/shortcuts/{shortcut}",
     *     operationId="shortcutDestroy",
     *     summary="Remove a shortcut",
     *     description="Removes a link from the user's start page.",
     *     tags={"Shortcuts"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="shortcut", description="A shortcut id from shortcutIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Shortcut deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized"
     *     )
     * )
     */
    public function destroy(Request $request, Shortcut $shortcut): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $shortcut), 403);

        $this->shortcutService->destroy($shortcut);

        return ApiResponse::success(null, 'Shortcut deleted successfully.');
    }
}
