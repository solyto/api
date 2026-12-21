<?php

namespace App\Api\Tags\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Tags\Models\Tag;
use App\Api\Tags\Requests\StoreTagRequest;
use App\Api\Tags\Requests\UpdateTagRequest;
use App\Api\Tags\Resources\TagResource;
use App\Api\Tags\Services\TagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController
{
    use HandlesApiAuth;

    public function __construct(private readonly TagService $tagService) {}

    /**
     * @OA\Get(
     *     path="/tags",
     *     operationId="tagIndex",
     *     summary="List tags",
     *     description="Returns the user's tags. Tags are shared by todos, notes, budget items and library books, movies, games, links and quotes: those take tag ids from here.",
     *     tags={"Tags"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tags retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Tag"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TagResource::collection($this->tagService->list($request->user())),
            'Tags retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/tags/{tag}",
     *     operationId="tagShow",
     *     summary="Get a tag",
     *     description="Returns one tag; it does not list what is tagged with it.",
     *     tags={"Tags"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="tag", description="A tag id from tagIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tag retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Tag")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, Tag $tag): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $tag), 403);

        return ApiResponse::success(new TagResource($tag), 'Tag retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/tags",
     *     operationId="tagStore",
     *     summary="Create a tag",
     *     description="Creates a tag usable in every module. Names are not unique; check tagIndex first to avoid a duplicate.",
     *     tags={"Tags"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", description="Tag name.", type="string", maxLength=50),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", minLength=7, maxLength=7, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Tag created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Tag")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTagRequest $request): JsonResponse
    {
        $tag = $this->tagService->create($request->user(), $request->validated());

        return ApiResponse::success(new TagResource($tag), 'Tag created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/tags/{tag}",
     *     operationId="tagUpdate",
     *     summary="Rename or recolour a tag",
     *     description="Changes only the fields sent; the change shows everywhere the tag is used.",
     *     tags={"Tags"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="tag", description="A tag id from tagIndex.",
     *         in="path",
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
     *             @OA\Property(property="name", description="Tag name.", type="string"),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF; null removes it.", type="string", minLength=7, maxLength=7, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tag updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Tag")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTagRequest $request, Tag $tag): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $tag), 403);

        $tag = $this->tagService->update($tag, $request->validated());

        return ApiResponse::success(new TagResource($tag), 'Tag updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/tags/{tag}",
     *     operationId="tagDestroy",
     *     summary="Delete a tag",
     *     description="Deletes a tag and removes it from everything tagged with it; the tagged entries are kept.",
     *     tags={"Tags"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="tag", description="A tag id from tagIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tag deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, Tag $tag): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $tag), 403);

        $this->tagService->destroy($tag);

        return ApiResponse::success(null, 'Tag deleted successfully.');
    }
}
