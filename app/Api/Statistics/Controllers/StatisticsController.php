<?php

namespace App\Api\Statistics\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Statistics\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatisticsController
{
    use HandlesApiAuth;

    public function __construct(private readonly StatisticsService $statisticsService) {}

    /**
     * @OA\Get(
     *     path="/statistics/overview",
     *     operationId="statisticsOverview",
     *     summary="Count users and entries on this server (admins only)",
     *     description="Returns instance-wide counts: users, confirmed and active users, and the number of todos, notes, events, contacts, library entries and so on across all users. Only admins may call it (403 otherwise); it says nothing about the calling user's own data.",
     *     tags={"Statistics"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Statistics retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized - Admin only"
     *     )
     * )
     */
    public function overview(Request $request): JsonResponse
    {
        abort_unless($this->isAdmin($request), 403);

        return ApiResponse::success(
            $this->statisticsService->overview(),
            'Statistics retrieved successfully.'
        );
    }
}
