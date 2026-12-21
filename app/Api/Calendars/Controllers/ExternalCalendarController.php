<?php

namespace App\Api\Calendars\Controllers;

use App\Api\ApiResponse;
use App\Api\Calendars\Models\ExternalCalendarAccount;
use App\Api\Calendars\Requests\ConnectExternalCalendarsRequest;
use App\Api\Calendars\Requests\StoreExternalCalendarAccountRequest;
use App\Api\Calendars\Requests\UpdateExternalCalendarAccountRequest;
use App\Api\Calendars\Resources\CalendarResource;
use App\Api\Calendars\Resources\ExternalCalendarAccountResource;
use App\Api\Calendars\Resources\ExternalCalendarCandidateResource;
use App\Api\Calendars\Services\ExternalCalendarService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExternalCalendarController
{
    use HandlesApiAuth;

    public function __construct(private readonly ExternalCalendarService $externalCalendarService) {}

    /**
     * @OA\Get(
     *     path="/calendars/external/accounts",
     *     operationId="calendarExternalAccountIndex",
     *     summary="List external CalDAV accounts",
     *     description="Returns the accounts on the user's own CalDAV servers (Nextcloud, iCloud, ...) with the calendars connected from each. Passwords are never returned.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Accounts retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/ExternalCalendarAccount"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listAccounts(Request $request): JsonResponse
    {
        return ApiResponse::success(
            ExternalCalendarAccountResource::collection($this->externalCalendarService->listAccounts($request->user())),
            'Accounts retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/calendars/external/accounts",
     *     operationId="calendarExternalAccountStore",
     *     x={"mcp": false},
     *     summary="Add an external CalDAV account",
     *     description="Stores an account on a CalDAV server (username and app password) if calendars are found there. Then connect calendars with calendarExternalAccountConnect.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"server_url","username","password"},
     *
     *             @OA\Property(property="server_url", description="The CalDAV server's URL.", type="string", maxLength=2048, example="https://cloud.example.com"),
     *             @OA\Property(property="username", description="The account's username.", type="string", maxLength=255),
     *             @OA\Property(property="password", type="string", maxLength=1024, description="App password; never returned")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Account added successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/ExternalCalendarAccount")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error (ValidationErrorResponse), or the server refused the account (ErrorResponse, errors[0] is external_url_not_allowed, external_server_unreachable, external_no_calendars or external_credentials_rejected)",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     ),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function storeAccount(StoreExternalCalendarAccountRequest $request): JsonResponse
    {
        $account = $this->externalCalendarService->createAccount($request->user(), $request->validated());

        return ApiResponse::success(new ExternalCalendarAccountResource($account), 'Account added successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/calendars/external/accounts/{account}",
     *     operationId="calendarExternalAccountUpdate",
     *     x={"mcp": false},
     *     summary="Change an external account's credentials",
     *     description="Replaces the account's app password (and username) after checking them against the server.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="account", in="path", required=true, description="An account id from calendarExternalAccountIndex.", @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"password"},
     *
     *             @OA\Property(property="username", description="The new username; omitted keeps the current one.", type="string", maxLength=255),
     *             @OA\Property(property="password", description="The new app password; never returned.", type="string", maxLength=1024)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Account updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/ExternalCalendarAccount")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Account not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error (ValidationErrorResponse), or the server refused the new credentials (ErrorResponse, errors[0] is external_url_not_allowed, external_server_unreachable, external_no_calendars or external_credentials_rejected)",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     ),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function updateAccount(UpdateExternalCalendarAccountRequest $request, ExternalCalendarAccount $account): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $account), 403);

        $account = $this->externalCalendarService->updateAccount($account, $request->validated());

        return ApiResponse::success(new ExternalCalendarAccountResource($account), 'Account updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/external/accounts/{account}",
     *     operationId="calendarExternalAccountDestroy",
     *     summary="Remove an external CalDAV account",
     *     description="Removes the account and its connected calendars from solyto; the calendars and events on the server are not touched.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="account", in="path", required=true, description="An account id from calendarExternalAccountIndex.", @OA\Schema(type="integer")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Account removed successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Account not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyAccount(Request $request, ExternalCalendarAccount $account): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $account), 403);

        $this->externalCalendarService->destroyAccount($request->user(), $account);

        return ApiResponse::success(null, 'Account removed successfully.');
    }

    /**
     * @OA\Get(
     *     path="/calendars/external/accounts/{account}/available",
     *     operationId="calendarExternalAccountAvailableIndex",
     *     summary="List calendars on an external account's server",
     *     description="Asks the account's CalDAV server which calendars it has, and whether each is already connected.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="account", in="path", required=true, description="An account id from calendarExternalAccountIndex.", @OA\Schema(type="integer")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendars retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/ExternalCalendarCandidate"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Account not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="The server refused the account; errors[0] is external_url_not_allowed, external_server_unreachable, external_no_calendars or external_credentials_rejected", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listAvailable(Request $request, ExternalCalendarAccount $account): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $account), 403);

        return ApiResponse::success(
            ExternalCalendarCandidateResource::collection($this->externalCalendarService->listAvailable($account)),
            'Calendars retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/calendars/external/accounts/{account}/calendars",
     *     operationId="calendarExternalAccountConnect",
     *     x={"mcp": false},
     *     summary="Connect calendars from an external account",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="account", in="path", required=true, description="An account id from calendarExternalAccountIndex.", @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"urls"},
     *
     *             @OA\Property(property="urls", type="array", description="url values from the available list", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Calendars connected successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Calendar"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Account not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error or a URL the server did not list (ValidationErrorResponse), or the server refused the account (ErrorResponse, errors[0] is external_url_not_allowed, external_server_unreachable, external_no_calendars or external_credentials_rejected)",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     ),
     *     @OA\Response(response=429, description="Too many requests - errors: [too_many_requests], meta.retry_after in seconds", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function connectCalendars(ConnectExternalCalendarsRequest $request, ExternalCalendarAccount $account): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $account), 403);

        return ApiResponse::success(
            CalendarResource::collection($this->externalCalendarService->connect($request->user(), $account, $request->validated('urls'))),
            'Calendars connected successfully.',
            201
        );
    }
}
