<?php

namespace App\Api\TimeTracking\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\TimeTracking\Models\TimeTrackingProject;
use App\Api\TimeTracking\Requests\StoreTimeTrackingProjectRequest;
use App\Api\TimeTracking\Requests\UpdateTimeTrackingProjectRequest;
use App\Api\TimeTracking\Resources\TimeTrackingProjectResource;
use App\Api\TimeTracking\Services\TimeTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimeTrackingProjectController
{
    use HandlesApiAuth;

    public function __construct(private readonly TimeTrackingService $timeTrackingService) {}

    /**
     * @OA\Get(
     *     path="/time-tracking/projects",
     *     operationId="timeTrackingProjectIndex",
     *     summary="List time-tracking projects",
     *     description="Returns the user's projects with their categories and all-time tracked minutes (total_duration). Every time entry belongs to one project.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking projects retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/TimeTrackingProject"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TimeTrackingProjectResource::collection($this->timeTrackingService->listProjects($request->user())),
            'Time tracking projects retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/time-tracking/projects/{project}",
     *     operationId="timeTrackingProjectShow",
     *     summary="Get a time-tracking project",
     *     description="Returns one project with its categories and all-time tracked minutes.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="project", description="A project id from timeTrackingProjectIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking project retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingProject")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, TimeTrackingProject $project): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $project), 403);

        $project = $this->timeTrackingService->findProject($project);

        return ApiResponse::success(
            new TimeTrackingProjectResource($project),
            'Time tracking project retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/time-tracking/projects",
     *     operationId="timeTrackingProjectStore",
     *     summary="Create a time-tracking project",
     *     description="Creates a project to track time on.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", description="Project name.", type="string", maxLength=255),
     *             @OA\Property(property="description", description="Free-text description.", type="string", maxLength=1000, nullable=true),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=7, nullable=true),
     *             @OA\Property(property="category_ids", description="Category ids from timeTrackingCategoryIndex.", type="array", @OA\Items(type="integer"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Time tracking project created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingProject")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTimeTrackingProjectRequest $request): JsonResponse
    {
        $project = $this->timeTrackingService->createProject($request->user(), $request->validated());

        return ApiResponse::success(
            new TimeTrackingProjectResource($project),
            'Time tracking project created successfully.',
            201
        );
    }

    /**
     * @OA\Put(
     *     path="/time-tracking/projects/{project}",
     *     operationId="timeTrackingProjectUpdate",
     *     summary="Update a time-tracking project",
     *     description="Changes only the fields sent; category_ids replaces all of the project's categories.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="project", description="A project id from timeTrackingProjectIndex.",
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
     *             @OA\Property(property="title", description="Project name.", type="string", maxLength=255),
     *             @OA\Property(property="description", description="Free-text description.", type="string", maxLength=1000, nullable=true),
     *             @OA\Property(property="color", description="Hex colour, e.g. #3366FF.", type="string", maxLength=7, nullable=true),
     *             @OA\Property(property="category_ids", description="Category ids from timeTrackingCategoryIndex; replaces the project's categories, [] or null removes them.", type="array", @OA\Items(type="integer"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking project updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingProject")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTimeTrackingProjectRequest $request, TimeTrackingProject $project): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $project), 403);

        $project = $this->timeTrackingService->updateProject($project, $request->validated());

        return ApiResponse::success(
            new TimeTrackingProjectResource($project),
            'Time tracking project updated successfully.'
        );
    }

    /**
     * @OA\Delete(
     *     path="/time-tracking/projects/{project}",
     *     operationId="timeTrackingProjectDestroy",
     *     summary="Delete a project and its time entries",
     *     description="Deletes a project together with all its time entries, permanently.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="project", description="A project id from timeTrackingProjectIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking project deleted successfully",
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
    public function destroy(Request $request, TimeTrackingProject $project): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $project), 403);

        $this->timeTrackingService->destroyProject($project);

        return ApiResponse::success(null, 'Time tracking project deleted successfully.');
    }
}
