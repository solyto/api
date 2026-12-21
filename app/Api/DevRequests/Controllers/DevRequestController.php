<?php

namespace App\Api\DevRequests\Controllers;

use App\Api\ApiResponse;
use App\Api\DevRequests\Models\DevRequest;
use App\Api\DevRequests\Requests\StoreDevRequestCommentRequest;
use App\Api\DevRequests\Requests\StoreDevRequestRequest;
use App\Api\DevRequests\Requests\UpdateDevRequestRequest;
use App\Api\DevRequests\Requests\VoteDevRequestRequest;
use App\Api\DevRequests\Resources\DevRequestCommentResource;
use App\Api\DevRequests\Resources\DevRequestResource;
use App\Api\DevRequests\Services\DevRequestService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DevRequestController
{
    use HandlesApiAuth;

    public function __construct(private readonly DevRequestService $devRequestService) {}

    /**
     * @OA\Get(
     *     path="/dev-requests",
     *     operationId="devRequestIndex",
     *     summary="List feature requests and bug reports",
     *     description="Returns every user's feature requests and bug reports to the solyto developers, highest vote score first, with their status. They are shared between all users.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Dev Requests retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/DevRequest"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            DevRequestResource::collection($this->devRequestService->list()),
            'Dev Requests retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/dev-requests/notice",
     *     operationId="devRequestNotice",
     *     summary="Get the developers' notice",
     *     description="Returns a short notice the developers show above the dev requests, or null.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Dev request notice retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="text", type="string", nullable=true, description="Plain text; null when there is no notice.")
     *             )
     *         )
     *     )
     * )
     */
    public function notice(): JsonResponse
    {
        return ApiResponse::success(['text' => $this->devRequestService->notice()], 'Dev request notice retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/dev-requests",
     *     operationId="devRequestStore",
     *     summary="Submit a feature request or bug report",
     *     description="Sends a feature request or bug report to the solyto developers; every user can see it. Check devRequestIndex for an existing one first and vote on it instead.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"type", "title", "description"},
     *
     *             @OA\Property(property="type", description="feature or bug.", type="string", enum={"feature", "bug"}),
     *             @OA\Property(property="title", description="Short title.", type="string", maxLength=255),
     *             @OA\Property(property="description", description="What is wanted or what went wrong.", type="string", maxLength=65535),
     *             @OA\Property(property="screenshot", type="string", maxLength=7000000, pattern="^data:image/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/]+=*$", nullable=true, description="PNG, JPEG, GIF or WebP image as a base64 data URI; the stored file extension follows the image content."),
     *             @OA\Property(property="screenshot_name", type="string", maxLength=255, nullable=true, description="Ignored; kept for older clients."),
     *             @OA\Property(property="priority", description="How important it is to the user, 1 (low) to 5 (high).", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="url", description="The solyto page it is about.", type="string", maxLength=255, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Dev Request created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/DevRequest")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreDevRequestRequest $request): JsonResponse
    {
        $devRequest = $this->devRequestService->create($request->user(), $request->validated());

        return ApiResponse::success(
            new DevRequestResource($devRequest),
            'Dev Request created successfully.',
            201
        );
    }

    /**
     * @OA\Put(
     *     path="/dev-requests/{devRequest}",
     *     operationId="devRequestUpdate",
     *     summary="Update a dev request (admins only)",
     *     description="Changes a dev request's fields, including its status; only admins may call it (403 otherwise).",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="devRequest", description="A dev request id from devRequestIndex.",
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
     *             @OA\Property(property="type", description="feature or bug.", type="string", enum={"feature", "bug"}),
     *             @OA\Property(property="status", description="Workflow status.", type="string", enum={"backlog", "pending", "in-progress", "waiting-for-deployment", "waiting-for-user", "completed", "cancelled"}),
     *             @OA\Property(property="title", description="Short title.", type="string", maxLength=255),
     *             @OA\Property(property="description", description="Full description.", type="string"),
     *             @OA\Property(property="screenshot", description="Stored screenshot path; null removes it.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="priority", description="1 (low) to 5 (high).", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="url", description="The solyto page it is about.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="fixed_in_version", description="The release that fixes it, e.g. 1.2.0.", type="string", maxLength=20, pattern="^\d+(\.\d+)*$", nullable=true, example="1.2.0")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Dev Request updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/DevRequest")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Unauthorized - Admin only", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateDevRequestRequest $request, DevRequest $devRequest): JsonResponse
    {
        abort_unless($this->isAdmin($request), 403);

        $devRequest = $this->devRequestService->update($devRequest, $request->validated());

        return ApiResponse::success(new DevRequestResource($devRequest), 'Dev Request updated successfully.');
    }

    /**
     * @OA\Post(
     *     path="/dev-requests/{devRequest}/vote",
     *     operationId="devRequestVote",
     *     summary="Vote on a dev request",
     *     description="Sets the user's up or down vote on a dev request; null or the same vote again removes it.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="devRequest", description="A dev request id from devRequestIndex.",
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
     *             required={"vote"},
     *
     *             @OA\Property(property="vote", type="string", enum={"up", "down"}, nullable=true, description="null removes the vote; the same value again toggles it off.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Vote recorded successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/DevRequest")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function vote(VoteDevRequestRequest $request, DevRequest $devRequest): JsonResponse
    {
        $devRequest = $this->devRequestService->vote($devRequest, $request->user(), $request->validated('vote'));

        return ApiResponse::success(new DevRequestResource($devRequest), 'Vote recorded successfully.');
    }

    /**
     * @OA\Get(
     *     path="/dev-requests/{devRequest}/comments",
     *     operationId="devRequestListComments",
     *     summary="List comments on a dev request",
     *     description="Returns the comments on a dev request, from all users and the developers.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="devRequest", description="A dev request id from devRequestIndex.",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Comments retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/DevRequestComment"))
     *         )
     *     )
     * )
     */
    public function listComments(DevRequest $devRequest): JsonResponse
    {
        $comments = $this->devRequestService->listComments($devRequest);

        return ApiResponse::success(
            DevRequestCommentResource::collection($comments),
            'Comments retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/dev-requests/{devRequest}/comments",
     *     operationId="devRequestStoreComment",
     *     summary="Comment on a dev request",
     *     description="Adds a comment to a dev request, visible to all users.",
     *     tags={"Dev Requests"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="devRequest", description="A dev request id from devRequestIndex.",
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
     *             required={"content"},
     *
     *             @OA\Property(property="content", description="The comment text.", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Comment created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/DevRequestComment")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function storeComment(StoreDevRequestCommentRequest $request, DevRequest $devRequest): JsonResponse
    {
        $comment = $this->devRequestService->createComment(
            $devRequest,
            $request->user(),
            $request->validated('content')
        );

        return ApiResponse::success(
            new DevRequestCommentResource($comment),
            'Comment created successfully.',
            201
        );
    }
}
