<?php

namespace App\Api\TimeTracking\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\TimeTracking\Models\TimeTrackingEntry;
use App\Api\TimeTracking\Models\TimeTrackingProject;
use App\Api\TimeTracking\Requests\StartTimeTrackingTimerRequest;
use App\Api\TimeTracking\Requests\StoreTimeTrackingEntryRequest;
use App\Api\TimeTracking\Requests\TimeTrackingStatisticsRequest;
use App\Api\TimeTracking\Requests\UpdateTimeTrackingEntryRequest;
use App\Api\TimeTracking\Resources\TimeTrackingEntryResource;
use App\Api\TimeTracking\Services\TimeTrackingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimeTrackingEntryController
{
    use HandlesApiAuth;

    public function __construct(private readonly TimeTrackingService $timeTrackingService) {}

    /**
     * @OA\Get(
     *     path="/time-tracking/entries",
     *     operationId="timeTrackingEntryIndex",
     *     summary="List time entries",
     *     description="Returns all of the user's time entries with their project, newest start first; a running timer has stopped_at null. For totals over a date range use timeTrackingEntryStatistics.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking entries retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/TimeTrackingEntry"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            TimeTrackingEntryResource::collection($this->timeTrackingService->listEntries($request->user())),
            'Time tracking entries retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/time-tracking/entries",
     *     operationId="timeTrackingEntryStore",
     *     summary="Log a finished time entry",
     *     description="Records time already spent on a project, either with exact start and stop times or as a duration on a day (has_exact_times false). To time something live, use timeTrackingEntryStart and timeTrackingEntryStop.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"started_at", "stopped_at", "duration_minutes", "project_id"},
     *
     *             @OA\Property(property="description", description="What was done.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", type="string", format="date-time", description="Start, YYYY-MM-DD HH:MM:SS; the day anchor when has_exact_times is false."),
     *             @OA\Property(property="stopped_at", type="string", format="date-time", description="End, not before started_at; informational when has_exact_times is false."),
     *             @OA\Property(property="duration_minutes", type="integer", minimum=1, description="Duration in minutes; the authoritative value, also for exact times."),
     *             @OA\Property(property="has_exact_times", type="boolean", description="False makes the entry duration-only; started_at's date then anchors it."),
     *             @OA\Property(property="project_id", description="A project id from timeTrackingProjectIndex.", type="string", format="uuid")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Time tracking entry created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingEntry")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreTimeTrackingEntryRequest $request): JsonResponse
    {
        $data = $request->validated();

        abort_unless($this->ownsProject($request, $data['project_id']), 403);

        $entry = $this->timeTrackingService->createEntry($request->user(), $data);

        return ApiResponse::success(
            new TimeTrackingEntryResource($entry),
            'Time tracking entry created successfully.',
            201
        );
    }

    /**
     * @OA\Put(
     *     path="/time-tracking/entries/{entry}",
     *     operationId="timeTrackingEntryUpdate",
     *     summary="Update a time entry",
     *     description="Changes only the fields sent; duration_minutes is not recalculated from the times, so send it too when changing them.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="entry", description="An entry id from timeTrackingEntryIndex.",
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
     *             @OA\Property(property="description", description="What was done.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", type="string", format="date-time", description="Day anchor when has_exact_times is false."),
     *             @OA\Property(property="stopped_at", type="string", format="date-time", nullable=true, description="Informational when has_exact_times is false."),
     *             @OA\Property(property="duration_minutes", type="integer", minimum=0, description="Authoritative value for duration-only entries."),
     *             @OA\Property(property="has_exact_times", type="boolean", description="Set or clear the exact-times flag; false makes the entry duration-only."),
     *             @OA\Property(property="project_id", description="A project id from timeTrackingProjectIndex.", type="string", format="uuid")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking entry updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingEntry")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateTimeTrackingEntryRequest $request, TimeTrackingEntry $entry): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $entry), 403);

        $validated = $request->validated();

        if (isset($validated['project_id'])) {
            abort_unless($this->ownsProject($request, $validated['project_id']), 403);
        }

        $entry = $this->timeTrackingService->updateEntry($entry, $validated);

        return ApiResponse::success(
            new TimeTrackingEntryResource($entry),
            'Time tracking entry updated successfully.'
        );
    }

    /**
     * @OA\Delete(
     *     path="/time-tracking/entries/{entry}",
     *     operationId="timeTrackingEntryDestroy",
     *     summary="Delete a time entry",
     *     description="Deletes a time entry (or a running timer) permanently.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="entry", description="An entry id from timeTrackingEntryIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Time tracking entry deleted successfully",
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
    public function destroy(Request $request, TimeTrackingEntry $entry): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $entry), 403);

        $this->timeTrackingService->destroyEntry($entry);

        return ApiResponse::success(null, 'Time tracking entry deleted successfully.');
    }

    /**
     * @OA\Post(
     *     path="/time-tracking/entries/start",
     *     operationId="timeTrackingEntryStart",
     *     summary="Start a timer",
     *     description="Starts a running entry on a project at the current time. Only one timer can run per user (409); stop it with timeTrackingEntryStop.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"project_id"},
     *
     *             @OA\Property(property="project_id", description="A project id from timeTrackingProjectIndex.", type="string", format="uuid"),
     *             @OA\Property(property="description", description="What is being worked on.", type="string", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Timer started successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingEntry")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="A timer is already running (only one active timer per user; stop it first)", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function start(StartTimeTrackingTimerRequest $request): JsonResponse
    {
        $validated = $request->validated();

        abort_unless($this->ownsProject($request, $validated['project_id']), 403);

        if ($this->timeTrackingService->hasRunningTimer($request->user())) {
            return ApiResponse::error('A timer is already running. Stop it first.', 409);
        }

        $entry = $this->timeTrackingService->startTimer($request->user(), $validated);

        return ApiResponse::success(
            new TimeTrackingEntryResource($entry),
            'Timer started successfully.',
            201
        );
    }

    /**
     * @OA\Post(
     *     path="/time-tracking/entries/{entry}/stop",
     *     operationId="timeTrackingEntryStop",
     *     summary="Stop a running timer",
     *     description="Stops a running entry now and sets its duration (at least 1 minute). 409 if it is already stopped.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="entry", description="The id of the running entry (stopped_at null) from timeTrackingEntryIndex or timeTrackingEntryStart.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Timer stopped successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/TimeTrackingEntry")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="Timer already stopped", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function stop(Request $request, TimeTrackingEntry $entry): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $entry), 403);

        if ($entry->stopped_at !== null) {
            return ApiResponse::error('This timer has already been stopped.', 409);
        }

        $entry = $this->timeTrackingService->stopTimer($entry);

        return ApiResponse::success(new TimeTrackingEntryResource($entry), 'Timer stopped successfully.');
    }

    /**
     * @OA\Get(
     *     path="/time-tracking/entries/statistics",
     *     operationId="timeTrackingEntryStatistics",
     *     summary="Total tracked time per project in a date range",
     *     description="Sums the duration of finished entries that started between from and to (whole days), per project and in total, optionally only for projects in given categories.",
     *     tags={"Time Tracking"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="from",
     *         in="query",
     *         required=true,
     *         description="First day, YYYY-MM-DD.",
     *
     *         @OA\Schema(type="string", format="date")
     *     ),
     *
     *     @OA\Parameter(
     *         name="to",
     *         in="query",
     *         required=true,
     *         description="Last day, YYYY-MM-DD, not before from; running timers are excluded.",
     *
     *         @OA\Schema(type="string", format="date")
     *     ),
     *
     *     @OA\Parameter(
     *         name="category_id",
     *         in="query",
     *         required=false,
     *         description="Only projects in this category, a category id from timeTrackingCategoryIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="category_ids",
     *         in="query",
     *         required=false,
     *         description="Comma-separated category ids from timeTrackingCategoryIndex, e.g. 3,7; only projects in any of them (combines with category_id).",
     *
     *         @OA\Schema(type="string", example="3,7")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Statistics retrieved successfully. total_minutes is scoped to the requested range, while a project's total_duration is all-time.",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="by_project", type="array", @OA\Items(
     *                     @OA\Property(property="project_id", type="string", format="uuid"),
     *                     @OA\Property(property="project_title", type="string"),
     *                     @OA\Property(property="color", type="string", nullable=true),
     *                     @OA\Property(property="total_minutes", type="integer")
     *                 )),
     *                 @OA\Property(property="total_minutes", type="integer"),
     *                 @OA\Property(property="from", type="string", format="date"),
     *                 @OA\Property(property="to", type="string", format="date")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function statistics(TimeTrackingStatisticsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $stats = $this->timeTrackingService->getStatistics(
            $request->user(),
            Carbon::parse($validated['from'])->startOfDay(),
            Carbon::parse($validated['to'])->endOfDay(),
            $this->timeTrackingService->statisticsCategoryIds($validated['category_ids'] ?? null, $validated['category_id'] ?? null),
        );

        return ApiResponse::success(array_merge($stats, [
            'from' => $validated['from'],
            'to' => $validated['to'],
        ]), 'Statistics retrieved successfully.');
    }

    private function ownsProject(Request $request, string $projectId): bool
    {
        $project = TimeTrackingProject::find($projectId);

        return $project !== null && $this->isResourceOwner($request, $project);
    }
}
