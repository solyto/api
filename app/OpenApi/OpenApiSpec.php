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
 * One tag per module; the MCP generator turns each tag into a toolset.
 *
 * @OA\Tag(name="Alerts", description="Rules that notify the user when a check-in tracker crosses a threshold or reaches a goal, plus ready-made suggestions.")
 *
 * @OA\Tag(name="Auth", description="Registration, login, tokens, passkeys, email verification and password reset.")
 *
 * @OA\Tag(name="Calendars", description="The user's CalDAV calendars and their events: listing by month, creating, editing and deleting events and single occurrences of recurring ones, sharing, invites, attached todos and notes, connected external calendars and imports.")
 *
 * @OA\Tag(name="Check-in", description="Daily check-ins: one value per tracker (mood, sleep, water, custom trackers, ...) per day, the trackers themselves and which days have entries.")
 *
 * @OA\Tag(name="Clipboard", description="A personal clipboard shared across the user's devices: text snippets, images and files.")
 *
 * @OA\Tag(name="Contacts", description="The user's CardDAV address books and the contacts in them, with photos and imports.")
 *
 * @OA\Tag(name="Dashboard", description="Quick add: guess what a line of text or a pasted URL is (todo, note, album, book, recipe, link, ...) and save it to the matching module.")
 *
 * @OA\Tag(name="Dev Requests", description="Feature requests and bug reports to the solyto developers, with votes and comments.")
 *
 * @OA\Tag(name="Export", description="Export of all the user's data as a ZIP download.")
 *
 * @OA\Tag(name="Feeds", description="RSS/Atom feed subscriptions, their items, feed discovery and the feeds friends follow.")
 *
 * @OA\Tag(name="Finances", description="Budgets with their income and expense entries, and wealth fields with values over time.")
 *
 * @OA\Tag(name="Friends", description="Other solyto users the user is friends with, and friend requests.")
 *
 * @OA\Tag(name="Goals", description="Targets on check-in trackers, such as at least 8 glasses of water a day.")
 *
 * @OA\Tag(name="Health", description="Service health check.")
 *
 * @OA\Tag(name="Integrations", description="Which third-party integrations are configured on this server.")
 *
 * @OA\Tag(name="Libraries - Books", description="The user's book library, book genres, new releases, recommendations and search/import from external book databases.")
 *
 * @OA\Tag(name="Libraries - Covers", description="Cover images stored for library entries.")
 *
 * @OA\Tag(name="Libraries - Games", description="The user's video game library, game genres and search/import from an external game database.")
 *
 * @OA\Tag(name="Libraries - Links", description="Saved links (bookmarks) and their categories.")
 *
 * @OA\Tag(name="Libraries - Movies", description="The user's movie and series library, genres, new releases, trailers and search/import from an external movie database.")
 *
 * @OA\Tag(name="Libraries - Music", description="The user's music library (albums), genres, new releases, recommendations and search/import from external music services.")
 *
 * @OA\Tag(name="Libraries - Plants", description="The user's plants with location, sunlight, size and care instructions.")
 *
 * @OA\Tag(name="Libraries - Quotes", description="Saved quotes.")
 *
 * @OA\Tag(name="Libraries - Recipes", description="Saved recipes, with import from a recipe web page.")
 *
 * @OA\Tag(name="Notes", description="Rich-text (HTML) notes in nested categories, hidden categories, the journal (one note per day), backlinks between notes and Markdown import.")
 *
 * @OA\Tag(name="Notifications", description="In-app notifications, notification settings and browser push subscriptions.")
 *
 * @OA\Tag(name="Plugins", description="Per-user plugin configuration and AI providers.")
 *
 * @OA\Tag(name="Shortcuts", description="Links the user pins to the start page, in a custom order.")
 *
 * @OA\Tag(name="Statistics", description="Instance-wide counts of users and stored entries, for admins only.")
 *
 * @OA\Tag(name="Tags", description="Tags shared by todos, notes and other entries across modules.")
 *
 * @OA\Tag(name="Telegram", description="Connecting the solyto Telegram bot and its daily messages.")
 *
 * @OA\Tag(name="Time Tracking", description="Time entries (start/stop timers or manual entries), projects, categories and time statistics.")
 *
 * @OA\Tag(name="Todos", description="Todos with subtasks, categories, workspaces that group categories, due dates and priorities.")
 *
 * @OA\Tag(name="Users", description="The user's account and profile, and admin-only user lists.")
 *
 * @OA\Tag(name="User Settings", description="The user's app preferences: language, timezone, formats, navigation, journal and check-in settings.")
 *
 * @OA\Tag(name="Weather", description="Today's weather for the user's configured city.")
 *
 * @OA\Tag(name="Widgets", description="Endpoints for the phone home-screen widgets and their notifications.")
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
