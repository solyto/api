<?php

namespace App\Api\CheckIn\Controllers;

use App\Api\ApiResponse;
use App\Api\CheckIn\Models\CheckInTracker;
use App\Api\CheckIn\Requests\ReorderCheckInTrackersRequest;
use App\Api\CheckIn\Requests\StoreCheckInTrackerRequest;
use App\Api\CheckIn\Requests\UpdateCheckInTrackerRequest;
use App\Api\CheckIn\Resources\CheckInTrackerResource;
use App\Api\CheckIn\Services\CheckInTrackerService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckInTrackerController
{
    use HandlesApiAuth;

    public function __construct(private readonly CheckInTrackerService $trackerService) {}

    /**
     * @OA\Get(
     *     path="/check-in/trackers",
     *     operationId="checkInTrackerIndex",
     *     description="Returns every tracker of the user, built-in ones (key set, e.g. mood) and own ones (key null), in display order, with enabled state and how many values each has.",
     *     summary="List the user's trackers, built-in and own, in their order",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Trackers retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/CheckInTracker"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            CheckInTrackerResource::collection($this->trackerService->list($request->user())),
            'Trackers retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/check-in/trackers",
     *     operationId="checkInTrackerStore",
     *     description="Creates an own tracker, e.g. Meditation as yes_no or Coffee as count; there is a per-user limit. Its values are set with checkInValuesSet.",
     *     summary="Create an own tracker",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "type"},
     *
     *             @OA\Property(property="name", description="Tracker name.", type="string", maxLength=50),
     *             @OA\Property(property="type", description="scale (1-5), yes_no (done or not) or count (a number). The sport type is built-in only.", type="string", enum={"scale", "yes_no", "count"}),
     *             @OA\Property(property="icon", description="Icon name from the app's icon set, lowercase letters, digits and dashes, e.g. coffee.", type="string", maxLength=64, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Tracker created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/CheckInTracker")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error (ValidationErrorResponse), or the tracker limit is reached (ErrorResponse, code limit_reached)", @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")}))
     * )
     */
    public function store(StoreCheckInTrackerRequest $request): JsonResponse
    {
        $tracker = $this->trackerService->create($request->user(), $request->validated());

        return ApiResponse::success(new CheckInTrackerResource($tracker), 'Tracker created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/check-in/trackers/order",
     *     operationId="checkInTrackerReorder",
     *     description="Sets the display order of all trackers; the first id comes first.",
     *     summary="Set the order of all of the user's trackers",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"ids"},
     *
     *             @OA\Property(property="ids", type="array", @OA\Items(type="integer"), description="Every tracker id of the user, in the new order")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Trackers reordered successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/CheckInTracker"))
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function reorder(ReorderCheckInTrackersRequest $request): JsonResponse
    {
        return ApiResponse::success(
            CheckInTrackerResource::collection($this->trackerService->reorder($request->user(), $request->validated('ids'))),
            'Trackers reordered successfully.'
        );
    }

    /**
     * @OA\Put(
     *     path="/check-in/trackers/{tracker}",
     *     operationId="checkInTrackerUpdate",
     *     description="Changes only the fields sent. Built-in trackers keep their name and icon, so only enabled and scored change there.",
     *     summary="Update a tracker; built-in trackers only take enabled and scored",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="tracker", description="A tracker id from checkInTrackerIndex.", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", description="Tracker name; own trackers only.", type="string", maxLength=50),
     *             @OA\Property(property="icon", description="Icon name, own trackers only.", type="string", maxLength=64, nullable=true),
     *             @OA\Property(property="enabled", description="false hides the tracker from the daily check-in; its values are kept.", type="boolean"),
     *             @OA\Property(property="scored", description="Whether its values count towards the day's score; scale trackers only.", type="boolean")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tracker updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/CheckInTracker")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateCheckInTrackerRequest $request, CheckInTracker $tracker): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $tracker), 403);

        return ApiResponse::success(
            new CheckInTrackerResource($this->trackerService->update($tracker, $request->validated())),
            'Tracker updated successfully.'
        );
    }

    /**
     * @OA\Delete(
     *     path="/check-in/trackers/{tracker}",
     *     operationId="checkInTrackerDestroy",
     *     description="Deletes one of the user's own trackers together with all its values, permanently. Built-in trackers cannot be deleted (422); disable them with checkInTrackerUpdate.",
     *     summary="Delete an own tracker with all its values; built-in trackers can only be disabled",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="tracker", description="A tracker id from checkInTrackerIndex.", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Tracker deleted successfully", @OA\JsonContent(ref="#/components/schemas/SuccessResponse")),
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Built-in tracker", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, CheckInTracker $tracker): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $tracker), 403);

        $this->trackerService->delete($tracker);

        return ApiResponse::success(null, 'Tracker deleted successfully.');
    }
}
