<?php

namespace App\Api\Users\Controllers;

use App\Api\ApiResponse;
use App\Api\Users\Resources\NotificationResource;
use App\Api\Users\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function __construct(private readonly NotificationService $notificationService) {}

    /**
     * @OA\Get(
     *     path="/notifications",
     *     operationId="notificationList",
     *     summary="List unread notifications",
     *     description="Returns the user's unread in-app notifications (alerts, shared calendars, friend requests, releases, ...), newest first.",
     *     tags={"Notifications"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notifications retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Notification"))
     *         )
     *     )
     * )
     */
    public function list(Request $request): JsonResponse
    {
        return ApiResponse::success(
            NotificationResource::collection($this->notificationService->listUnread($request->user())),
            'Notifications retrieved successfully.'
        );
    }

    /**
     * @OA\Put(
     *     path="/notifications/{notification}/read",
     *     operationId="notificationMarkRead",
     *     description="Marks one in-app notification as read; it then no longer appears in notificationList.",
     *     summary="Mark notification as read",
     *     tags={"Notifications"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="notification",
     *         in="path",
     *         description="A notification id from notificationList.",
     *         required=true,
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notification marked as read successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items())
     *         )
     *     )
     * )
     */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $this->notificationService->markRead($request->user(), $id);

        return ApiResponse::success([], 'Notification marked as read successfully.');
    }

    /**
     * @OA\Post(
     *     path="/notifications/read-all",
     *     operationId="notificationMarkAllRead",
     *     description="Marks all of the user's unread in-app notifications as read.",
     *     summary="Mark all notifications as read",
     *     tags={"Notifications"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="All notifications marked as read",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items())
     *         )
     *     )
     * )
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $this->notificationService->markAllRead($request->user());

        return ApiResponse::success([], 'All notifications marked as read.');
    }
}
