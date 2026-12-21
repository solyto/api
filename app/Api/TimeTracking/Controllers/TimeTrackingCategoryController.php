<?php

namespace App\Api\TimeTracking\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\TimeTracking\Models\TimeTrackingCategory;
use App\Api\TimeTracking\Requests\StoreTimeTrackingCategoryRequest;
use App\Api\TimeTracking\Requests\UpdateTimeTrackingCategoryRequest;
use App\Api\TimeTracking\Resources\TimeTrackingCategoryResource;
use App\Api\TimeTracking\Services\TimeTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimeTrackingCategoryController
{
    use HandlesApiAuth;

    public function __construct(private readonly TimeTrackingService $timeTrackingService) {}

    /**
     * @OA\Get(
     *     path="/time-tracking/categories",
     *     operationId="timeTrackingCategoryIndex",
     *     summary="List time-tracking categories",
     *     description="Returns the user's categories for grouping time-tracking projects (e.g. Client work, Learning); a project can be in several.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking categories retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/TimeTrackingCategory"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TimeTrackingCategoryResource::collection($this->timeTrackingService->listCategories($request->user())),
            'Time tracking categories retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/time-tracking/categories",
     *     operationId="timeTrackingCategoryStore",
     *     summary="Create a time-tracking category",
     *     description="Creates a category; add projects to it with timeTrackingProjectUpdate (category_ids).",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", description="Category name.", type="string", maxLength=255),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=7, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Time tracking category created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingCategory")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTimeTrackingCategoryRequest $request): JsonResponse
    {
        $category = $this->timeTrackingService->createCategory($request->user(), $request->validated());

        return ApiResponse::success(
            new TimeTrackingCategoryResource($category),
            'Time tracking category created successfully.',
            201
        );
    }

    /**
     * @OA\Put(
     *     path="/time-tracking/categories/{category}",
     *     operationId="timeTrackingCategoryUpdate",
     *     summary="Update a time-tracking category",
     *     description="Changes only the fields sent.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="category", description="A category id from timeTrackingCategoryIndex.",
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
     *             @OA\Property(property="title", description="Category name.", type="string", maxLength=255),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=7, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking category updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingCategory")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTimeTrackingCategoryRequest $request, TimeTrackingCategory $category): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $category), 403);

        $category = $this->timeTrackingService->updateCategory($category, $request->validated());

        return ApiResponse::success(
            new TimeTrackingCategoryResource($category),
            'Time tracking category updated successfully.'
        );
    }

    /**
     * @OA\Delete(
     *     path="/time-tracking/categories/{category}",
     *     operationId="timeTrackingCategoryDestroy",
     *     summary="Delete a time-tracking category",
     *     description="Deletes a category; its projects and entries are kept.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="category", description="A category id from timeTrackingCategoryIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking category deleted successfully",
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
    public function destroy(Request $request, TimeTrackingCategory $category): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $category), 403);

        $this->timeTrackingService->destroyCategory($category);

        return ApiResponse::success(null, 'Time tracking category deleted successfully.');
    }
}
