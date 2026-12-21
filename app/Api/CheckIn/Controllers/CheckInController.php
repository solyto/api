<?php

namespace App\Api\CheckIn\Controllers;

use App\Api\ApiResponse;
use App\Api\CheckIn\Requests\ListCheckInMarksRequest;
use App\Api\CheckIn\Requests\ListCheckInValuesRequest;
use App\Api\CheckIn\Requests\SetCheckInValuesRequest;
use App\Api\CheckIn\Requests\StoreCheckInRequest;
use App\Api\CheckIn\Resources\CheckInResource;
use App\Api\CheckIn\Resources\CheckInValueResource;
use App\Api\CheckIn\Services\CheckInService;
use Illuminate\Support\Arr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckInController
{
    public function __construct(private readonly CheckInService $checkInService) {}

    /**
     * @OA\Get(
     *     path="/check-in",
     *     operationId="checkInIndex",
     *     summary="List daily check-ins of the built-in trackers",
     *     description="Returns one item per day with the values of the built-in trackers (mood, sleep, ...) as fields; the user's own trackers are not included. Prefer checkInValuesIndex, which covers every tracker.",
     *     tags={"Check-in"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Check-in data retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/CheckIn"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            CheckInResource::collection($this->checkInService->days($request->user())),
            'Check-in data retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/check-in/marks",
     *     operationId="checkInMarks",
     *     description="Returns the dates between from and to (inclusive, at most 366 days apart) that have at least one tracker value.",
     *     summary="List dates with a check-in",
     *     tags={"Check-in"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="from", description="First date, YYYY-MM-DD.", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", description="Last date, YYYY-MM-DD; not before from and at most 366 days after it.", in="query", required=true, @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Check-in marks retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(type="string", format="date"))
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function marks(ListCheckInMarksRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->checkInService->marks($request->user(), $request->validated('from'), $request->validated('to')),
            'Check-in marks retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/check-in",
     *     operationId="checkInStore",
     *     summary="Save a day's built-in tracker values",
     *     description="Sets the built-in trackers' values for one day, one field per tracker key; fields left out stay as they are. Own trackers cannot be set here; prefer checkInValuesSet, which works for every tracker.",
     *     tags={"Check-in"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"date"},
     *
     *             @OA\Property(property="date", description="The day, YYYY-MM-DD.", type="string", format="date"),
     *             @OA\Property(property="mood", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="water", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="sleep", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="dreams", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="work", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="sports", description="Sport done: 1-6 (one of the user's selected sports); null clears it.", type="integer", enum={1,2,3,4,5,6}, nullable=true),
     *             @OA\Property(property="food_quality", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="food_amount", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="menstruation", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="alcohol", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="smoking", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true),
     *             @OA\Property(property="social_life", description="1 (worst) to 5 (best); null clears it.", type="integer", enum={1,2,3,4,5}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Check-in data created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/CheckIn")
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
    public function store(StoreCheckInRequest $request): JsonResponse
    {
        $data = $request->validated();
        $checkIn = $this->checkInService->saveDay($request->user(), $data['date'], Arr::except($data, 'date'));

        return ApiResponse::success(
            new CheckInResource($checkIn),
            'Check-in data created successfully.',
            201
        );
    }

    /**
     * @OA\Get(
     *     path="/check-in/values",
     *     operationId="checkInValuesIndex",
     *     description="Returns one item per tracker and day that has a value, for built-in and own trackers. Without from/to, every value of the user. Tracker names and types are in checkInTrackerIndex.",
     *     summary="List the values of all of the user's trackers, optionally within a date range",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="from", in="query", required=false, description="First day, YYYY-MM-DD, inclusive.", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, description="Last day, YYYY-MM-DD, inclusive.", @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Check-in values retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/CheckInValue"))
     *         )
     *     )
     * )
     */
    public function values(ListCheckInValuesRequest $request): JsonResponse
    {
        $values = $this->checkInService->values($request->user(), $request->validated('from'), $request->validated('to'));

        return ApiResponse::success(
            CheckInValueResource::collection($values),
            'Check-in values retrieved successfully.'
        );
    }

    /**
     * @OA\Put(
     *     path="/check-in/values",
     *     operationId="checkInValuesSet",
     *     description="Saves the values of several trackers for one day, all together or not at all. Value ranges depend on the tracker type: scale 1-5, yes_no 1 (null for no), count 0-1000000, sport 1-6.",
     *     summary="Set or clear the values of one day in one go",
     *     tags={"Check-in"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"date", "values"},
     *
     *             @OA\Property(property="date", description="The day, YYYY-MM-DD.", type="string", format="date"),
     *             @OA\Property(
     *                 property="values", description="One entry per tracker: tracker_id from checkInTrackerIndex (each at most once) and value, null to clear it.",
     *                 type="array",
     *                 minItems=1,
     *                 maxItems=100,
     *
     *                 @OA\Items(
     *                     required={"tracker_id", "value"},
     *
     *                     @OA\Property(property="tracker_id", type="integer", description="Each tracker at most once"),
     *                     @OA\Property(property="value", type="integer", nullable=true, description="null clears the value")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Check-in values saved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", description="The stored values; cleared ones are left out", @OA\Items(ref="#/components/schemas/CheckInValue"))
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function setValues(SetCheckInValuesRequest $request): JsonResponse
    {
        $values = $this->checkInService->setValues($request->user(), $request->validated('date'), $request->validated('values'));

        return ApiResponse::success(
            CheckInValueResource::collection($values),
            'Check-in values saved successfully.'
        );
    }
}
