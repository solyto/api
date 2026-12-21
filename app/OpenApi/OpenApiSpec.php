<?php

namespace App\OpenApi;

/**
 * @OA\Info(
 *     title="Solyto API",
 *     version="1.0.0",
 *     description="Solyto REST API — all responses are JSON wrapped in the standard envelope."
 * )
 *
 * @OA\Server(url="/api/v1", description="API Server")
 *
 * @OA\SecurityScheme(
 *     securityScheme="sanctum",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT"
 * )
 *
 * --- STANDARD RESPONSE ENVELOPE SCHEMAS ---
 * Every endpoint wraps its payload inside one of these two schemas.
 *
 * @OA\Schema(
 *     schema="SuccessResponse",
 *
 *     @OA\Property(property="success", type="boolean", example=true),
 *     @OA\Property(property="message", type="string", example="Success"),
 *     @OA\Property(property="data", type="object", nullable=true),
 *     @OA\Property(property="timestamp", type="string", format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="ErrorResponse",
 *
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(property="message", type="string", example="An error occurred"),
 *     @OA\Property(property="timestamp", type="string", format="date-time"),
 *     @OA\Property(property="errors", type="object", nullable=true),
 *     @OA\Property(
 *         property="meta",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="retry_after", type="integer", nullable=true, description="Seconds until a rate-limited request may be retried (429 only)")
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="PaginationMeta",
 *
 *     @OA\Property(property="current_page", type="integer"),
 *     @OA\Property(property="last_page", type="integer"),
 *     @OA\Property(property="per_page", type="integer"),
 *     @OA\Property(property="total", type="integer"),
 *     @OA\Property(property="from", type="integer", nullable=true),
 *     @OA\Property(property="to", type="integer", nullable=true),
 *     @OA\Property(property="has_more_pages", type="boolean")
 * )
 *
 * @OA\Schema(
 *     schema="EventListingMeta",
 *
 *     @OA\Property(property="unavailable_calendars", type="array", description="Ids of external calendars whose server could not be reached; their events are missing from data", @OA\Items(type="integer")),
 *     @OA\Property(property="credentials_rejected_calendars", type="array", description="The ids from unavailable_calendars whose server rejected the account's username or app password (change the app password rather than wait)", @OA\Items(type="integer"))
 * )
 *
 * @OA\Schema(
 *     schema="ValidationErrorResponse",
 *
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(property="message", type="string", example="Validation error"),
 *     @OA\Property(property="timestamp", type="string", format="date-time"),
 *     @OA\Property(property="errors", type="object")
 * )
 *
 * The health route is a closure in routes/api.php, so its operation lives here.
 *
 * @OA\Get(
 *     path="/health",
 *     operationId="healthShow",
 *     summary="Health check",
 *     tags={"Health"},
 *
 *     @OA\Response(
 *         response=200,
 *         description="API is up; app and version are repeated at the top level for app builds up to 1.0.15",
 *
 *         @OA\JsonContent(
 *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
 *
 *             @OA\Property(property="data", type="object",
 *                 @OA\Property(property="status", type="string", example="OK"),
 *                 @OA\Property(property="app", type="string", example="solyto"),
 *                 @OA\Property(property="version", type="string")
 *             ),
 *             @OA\Property(property="app", type="string", example="solyto"),
 *             @OA\Property(property="version", type="string")
 *         )
 *     )
 * )
 */
class OpenApiSpec {}
