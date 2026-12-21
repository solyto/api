<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Models\LibraryLink;
use App\Api\Libraries\Requests\Links\StoreLibraryLinkRequest;
use App\Api\Libraries\Requests\Links\UpdateLibraryLinkRequest;
use App\Api\Libraries\Resources\LibraryLinkResource;
use App\Api\Libraries\Services\LibraryLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryLinkController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryLinkService $libraryLinkService) {}

    /**
     * @OA\Get(
     *     path="/libraries/links",
     *     operationId="libraryLinkIndex",
     *     summary="List saved links",
     *     description="Returns all of the user's saved links (bookmarks) with tags and category, newest first. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Links retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryLink"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryLinkResource::collection($this->libraryLinkService->list($request->user())),
            'Links retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/links/{link}",
     *     operationId="libraryLinkShow",
     *     summary="Get a link",
     *     description="Returns one link from the user's library.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="link",
     *         in="path",
     *         required=true,
     *         description="A link id from libraryLinkIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Link retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryLink")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Link not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryLink $link): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $link), 403);

        $link = $this->libraryLinkService->find($link);

        return ApiResponse::success(new LibraryLinkResource($link), 'Link retrieved successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/links/newest",
     *     operationId="libraryLinkNewest",
     *     summary="List the 5 newest links",
     *     description="Returns the 5 most recently saved links, without tags or category.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Links retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryLink"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function newest(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryLinkResource::collection($this->libraryLinkService->newest($request->user())),
            'Links retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/links",
     *     operationId="libraryLinkStore",
     *     summary="Add a link",
     *     description="Adds a link to the user's library.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="title", description="Title; when left out, the page's title is fetched from the URL.", type="string", maxLength=255),
     *             @OA\Property(property="url", description="The URL to save.", type="string", format="uri", maxLength=255),
     *             @OA\Property(property="is_favorite", description="Marks the link as a favorite.", type="boolean"),
     *             @OA\Property(property="cover_path", description="URL of a preview image; it is downloaded and stored by solyto.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex.", type="array", items={}, nullable=true),
     *             @OA\Property(property="category_id", description="A category id from libraryLinkCategoryIndex.", type="integer", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Link created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryLink")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryLinkRequest $request): JsonResponse
    {
        $link = $this->libraryLinkService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryLinkResource($link), 'Link created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/links/{link}",
     *     operationId="libraryLinkUpdate",
     *     summary="Update a link",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="link",
     *         in="path",
     *         required=true,
     *         description="A link id from libraryLinkIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", description="Title.", type="string", maxLength=255),
     *             @OA\Property(property="url", description="The URL.", type="string", format="uri", maxLength=255),
     *             @OA\Property(property="is_favorite", description="Marks the link as a favorite.", type="boolean"),
     *             @OA\Property(property="cover_path", description="URL of a preview image; it is downloaded and stored by solyto.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex; replaces the entry's tags, [] or null removes them.", type="array", items={}, nullable=true),
     *             @OA\Property(property="category_id", description="A category id from libraryLinkCategoryIndex; null removes the category.", type="integer", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Link updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryLink")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryLinkRequest $request, LibraryLink $link): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $link), 403);

        $link = $this->libraryLinkService->update($link, $request->validated());

        return ApiResponse::success(new LibraryLinkResource($link), 'Link updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/links/{link}",
     *     operationId="libraryLinkDestroy",
     *     summary="Delete a link",
     *     description="Removes a link from the user's library permanently.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="link",
     *         in="path",
     *         required=true,
     *         description="A link id from libraryLinkIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Link deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, LibraryLink $link): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $link), 403);

        $this->libraryLinkService->destroy($link);

        return ApiResponse::success(null, 'Link deleted successfully.');
    }
}
