<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Models\LibraryLinkCategory;
use App\Api\Libraries\Requests\Links\StoreLibraryLinkCategoryRequest;
use App\Api\Libraries\Requests\Links\UpdateLibraryLinkCategoryRequest;
use App\Api\Libraries\Resources\LibraryLinkCategoryResource;
use App\Api\Libraries\Services\LibraryLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryLinkCategoryController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryLinkService $libraryLinkService) {}

    /**
     * @OA\Get(
     *     path="/libraries/links/categories",
     *     operationId="libraryLinkCategoryIndex",
     *     summary="List link categories",
     *     description="Returns the user's categories for saved links, sorted by title.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Categories retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryLinkCategory"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryLinkCategoryResource::collection($this->libraryLinkService->listCategories($request->user())),
            'Categories retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/links/categories",
     *     operationId="libraryLinkCategoryStore",
     *     summary="Create a link category",
     *     description="Creates a category for saved links.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", description="Category name.", type="string", maxLength=255),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Category created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryLinkCategory")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryLinkCategoryRequest $request): JsonResponse
    {
        $category = $this->libraryLinkService->createCategory($request->user(), $request->validated());

        return ApiResponse::success(new LibraryLinkCategoryResource($category), 'Category created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/links/categories/{category}",
     *     operationId="libraryLinkCategoryUpdate",
     *     summary="Update a link category",
     *     description="Changes a link category's title or colour.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="category",
     *         in="path",
     *         required=true,
     *         description="A category id from libraryLinkCategoryIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", description="Category name.", type="string", maxLength=255),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Category updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryLinkCategory")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryLinkCategoryRequest $request, LibraryLinkCategory $category): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $category), 403);

        $category = $this->libraryLinkService->updateCategory($category, $request->validated());

        return ApiResponse::success(new LibraryLinkCategoryResource($category), 'Category updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/links/categories/{category}",
     *     operationId="libraryLinkCategoryDestroy",
     *     summary="Delete a link category and its links",
     *     description="Deletes a link category together with every link in it, permanently. To keep the links, move them with libraryLinkUpdate first.",
     *     tags={"Libraries - Links"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="category",
     *         in="path",
     *         required=true,
     *         description="A category id from libraryLinkCategoryIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Category deleted successfully",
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
    public function destroy(Request $request, LibraryLinkCategory $category): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $category), 403);

        $this->libraryLinkService->destroyCategory($category);

        return ApiResponse::success(null, 'Category deleted successfully.');
    }
}
