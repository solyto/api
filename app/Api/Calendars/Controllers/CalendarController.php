<?php

namespace App\Api\Calendars\Controllers;

use App\Api\ApiResponse;
use App\Api\Calendars\DTOs\EventListingDTO;
use App\Api\Calendars\Requests\ShareCalendarRequest;
use App\Api\Calendars\Requests\StoreCalendarRequest;
use App\Api\Calendars\Requests\StoreEventRequest;
use App\Api\Calendars\Requests\UpdateCalendarRequest;
use App\Api\Calendars\Requests\UpdateEventRequest;
use App\Api\Calendars\Resources\CalendarResource;
use App\Api\Calendars\Resources\EventResource;
use App\Api\Calendars\Services\CalendarService;
use App\Api\Calendars\Services\EventAttachmentService;
use App\Api\HandlesApiAuth;
use App\Api\Users\Models\User;
use App\Dav\DTOs\EventDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController
{
    use HandlesApiAuth;

    public function __construct(
        private readonly CalendarService $calendarService,
        private readonly EventAttachmentService $attachmentService,
    ) {}

    /**
     * @OA\Get(
     *     path="/calendars",
     *     operationId="calendarIndex",
     *     summary="List calendars",
     *     description="Returns the user's calendars in display order: their own, ones friends share with them (is_shared, possibly is_read_only), pending share invites (invite_status) and connected external CalDAV calendars (is_external). Use the id as instanceId in the other calendar operations.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendars retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Calendar"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listCalendars(Request $request): JsonResponse
    {
        return ApiResponse::success(
            CalendarResource::collection($this->calendarService->list($request->user())),
            'Calendars retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/calendars",
     *     operationId="calendarStore",
     *     summary="Create a calendar",
     *     description="Creates an empty calendar. Names must be unique per user (409 otherwise).",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", description="The calendar name.", type="string", maxLength=255, example="Work Calendar")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Calendar created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Calendar")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="Calendar already exists", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function storeCalendar(StoreCalendarRequest $request): JsonResponse
    {
        $data = $request->validated();

        $calendar = $this->calendarService->create($request->user(), $data);

        return ApiResponse::success(new CalendarResource($calendar), 'Calendar created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/calendars/{instanceId}",
     *     operationId="calendarUpdateColor",
     *     summary="Change a calendar's colour",
     *     description="Sets a calendar's display colour; it cannot rename the calendar.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="color", type="string", pattern="^(#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?|var\(--color-c-neutral-2\))$", description="Hex colour; the CSS variable is what app builds up to 1.1.4 send for a calendar without a colour and changes nothing", example="#FF5733")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Calendar")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateCalendarColor(UpdateCalendarRequest $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $calendar = $this->calendarService->updateColor($request->user(), $instanceId, $calendar, $request->validated('color'));

        return ApiResponse::success(new CalendarResource($calendar), 'Calendar updated successfully.');
    }

    /**
     * @OA\Put(
     *     path="/calendars/order",
     *     operationId="calendarReorder",
     *     summary="Reorder calendars",
     *     description="Sets the display order of the user's calendars: the first id in order is shown first.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"order"},
     *
     *             @OA\Property(property="order", type="array", description="Every calendar id from calendarIndex, in the new display order.", @OA\Items(type="integer"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar order updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateCalendarsOrder(Request $request): JsonResponse
    {
        $validated = $request->validate(['order' => 'required|array', 'order.*' => 'integer']);

        $this->calendarService->updateOrder($request->user(), $validated['order']);

        return ApiResponse::success(null, 'Calendar order updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/{instanceId}",
     *     operationId="calendarDestroy",
     *     summary="Delete a calendar and its events",
     *     description="Deletes a calendar with all its events permanently; friends it was shared with lose it too. For a calendar shared with the user, use calendarUnsubscribe instead.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyCalendar(Request $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $this->calendarService->destroy($request->user(), $calendar);

        return ApiResponse::success(null, 'Calendar deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/calendars/events/{yearMonth}",
     *     operationId="calendarEventIndex",
     *     summary="List events around a month",
     *     description="Returns the events of all the user's calendars from 3 months before to 3 months after the given month (a 7-month window). Each occurrence of a recurring event is its own item with the same uri and its own original_start_date. Times are local to the user's timezone. Check meta for external calendars that could not be read.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="yearMonth",
     *         in="path",
     *         required=true,
     *         description="The month in the middle of the window, YYYY-MM.",
     *
     *         @OA\Schema(type="string", example="2024-01")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar events retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Event")),
     *             @OA\Property(property="meta", ref="#/components/schemas/EventListingMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listEvents(Request $request, string $yearMonth): JsonResponse
    {
        return $this->eventListing($this->calendarService->listEvents($request->user(), $yearMonth));
    }

    /**
     * @OA\Get(
     *     path="/calendars/events/widget",
     *     operationId="calendarEventUpcoming",
     *     summary="List events of the next 3 days",
     *     description="Returns the events of all the user's calendars from the start of today (user's timezone) to 3 days later, recurring events expanded into occurrences. Use calendarEventIndex for other dates.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar events retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Event")),
     *             @OA\Property(property="meta", ref="#/components/schemas/EventListingMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listWidgetEvents(Request $request): JsonResponse
    {
        return $this->eventListing($this->calendarService->listWidgetEvents($request->user()));
    }

    /**
     * @OA\Post(
     *     path="/calendars/{instanceId}/events",
     *     operationId="calendarEventStore",
     *     summary="Create an event",
     *     description="Creates an event, optionally recurring, in a calendar the user can write to. For an external calendar the event is written to its CalDAV server.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "start_date", "end_date", "is_all_day", "calendar_id"},
     *
     *             @OA\Property(property="title", description="The event title.", type="string", maxLength=255, example="Team Meeting"),
     *             @OA\Property(property="start_date", description="Start, YYYY-MM-DD HH:MM:SS in the user's timezone (from their settings); for an all-day event the date, YYYY-MM-DD.", type="string", format="date-time", example="2024-01-15 10:00:00"),
     *             @OA\Property(property="end_date", description="End, same format as start_date. For an all-day event the last day it covers.", type="string", format="date-time", example="2024-01-15 11:00:00"),
     *             @OA\Property(property="description", description="Free-text description. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Weekly sync meeting"),
     *             @OA\Property(property="location", description="Where it takes place. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Conference Room A"),
     *             @OA\Property(property="is_all_day", description="true for an event without times.", type="boolean", example=false),
     *             @OA\Property(property="calendar_id", description="The same calendar id as instanceId.", type="integer", example=1),
     *             @OA\Property(property="is_recurring", description="true for a repeating event (then recurrence_rule is required); on update, false removes the repetition.", type="boolean", example=false),
     *             @OA\Property(property="recurrence_rule", description="iCalendar RRULE without the RRULE: prefix, e.g. FREQ=WEEKLY;BYDAY=MO,WE or FREQ=MONTHLY;INTERVAL=2.", type="string", nullable=true, example="FREQ=WEEKLY"),
     *             @OA\Property(property="recurrence_end", description="Last date the series may occur on, YYYY-MM-DD; null for no end.", type="string", format="date", nullable=true, example="2024-12-31")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Event created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Event")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="The calendar is shared with the user read-only", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=503, description="External calendar: its server is unavailable; errors: [external_server_unavailable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function storeEvent(StoreEventRequest $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $dto = EventDTO::fromRequest($request->validated(), $calendar, $request->user());
        $event = $this->calendarService->createEvent($request->user(), $calendar, $dto);

        return ApiResponse::success(new EventResource($event), 'Event created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/calendars/{instanceId}/events/{eventUri}",
     *     operationId="calendarEventUpdate",
     *     summary="Update an event or a whole series",
     *     description="Replaces the event's fields; for a recurring event this changes every occurrence (use calendarEventOccurrenceUpdate for one). title, start_date, end_date, is_all_day, calendar_id and etag are always required. A different calendar_id moves the event to that calendar.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="The id of the calendar the event is in now, from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="eventUri",
     *         in="path",
     *         required=true,
     *         description="The event's uri (not its id) from calendarEventIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "start_date", "end_date", "is_all_day", "calendar_id", "etag"},
     *
     *             @OA\Property(property="title", description="The event title.", type="string", maxLength=255, example="Team Meeting"),
     *             @OA\Property(property="start_date", description="Start, YYYY-MM-DD HH:MM:SS in the user's timezone (from their settings); for an all-day event the date, YYYY-MM-DD.", type="string", format="date-time", example="2024-01-15 10:00:00"),
     *             @OA\Property(property="end_date", description="End, same format as start_date. For an all-day event the last day it covers.", type="string", format="date-time", example="2024-01-15 11:00:00"),
     *             @OA\Property(property="description", description="Free-text description. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Weekly sync meeting"),
     *             @OA\Property(property="location", description="Where it takes place. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Conference Room A"),
     *             @OA\Property(property="is_all_day", description="true for an event without times.", type="boolean", example=false),
     *             @OA\Property(property="calendar_id", description="The calendar the event should be in: the current instanceId, or another calendar id to move it.", type="integer", example=1),
     *             @OA\Property(property="is_recurring", description="true for a repeating event (then recurrence_rule is required); on update, false removes the repetition.", type="boolean", example=false),
     *             @OA\Property(property="recurrence_rule", description="iCalendar RRULE without the RRULE: prefix, e.g. FREQ=WEEKLY;BYDAY=MO,WE or FREQ=MONTHLY;INTERVAL=2.", type="string", nullable=true, example="FREQ=WEEKLY"),
     *             @OA\Property(property="recurrence_end", description="Last date the series may occur on, YYYY-MM-DD; null for no end.", type="string", format="date", nullable=true, example="2024-12-31"),
     *             @OA\Property(property="occurrence_start_date", type="string", format="date-time", nullable=true, example="2024-01-17 10:00:00", description="For a series edit: the listed start of the occurrence that was edited. The series moves by the difference between start_date and this value; without it, start_date becomes the series start."),
     *             @OA\Property(property="etag", description="The event's etag from calendarEventIndex; a stale etag of an external calendar's event fails with 412.", type="string", example="abc123")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Event updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Event")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="The calendar (or the target calendar of a move) is shared with the user read-only; errors: [calendar_read_only]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or Event not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=412, description="External calendar: the event was changed on its server; errors: [external_event_changed]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error (ValidationErrorResponse), or an event of an external calendar that cannot be read (ErrorResponse, errors: [external_event_unreadable])",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     ),
     *     @OA\Response(response=503, description="External calendar: its server is unavailable; errors: [external_server_unavailable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function updateEvent(UpdateEventRequest $request, int $instanceId, string $eventUri): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $event = $this->calendarService->getEvent($calendar, $eventUri);

        if ($event === null) {
            return ApiResponse::error('Event does not exist', 404);
        }

        $targetCalendarId = (int) $request->validated('calendar_id');

        if ($targetCalendarId !== $instanceId) {
            $targetCalendar = $this->calendarService->get($request->user(), $targetCalendarId);

            if ($targetCalendar === null) {
                return ApiResponse::error('Target calendar does not exist', 404);
            }

            $event->updateFromRequest($request, $request->user());

            $newEvent = $this->calendarService->moveEvent($request->user(), $calendar, $targetCalendar, $event);

            if ($newEvent === null) {
                return ApiResponse::error('Unable to move event to new calendar', 500);
            }

            return ApiResponse::success(new EventResource($newEvent), 'Event moved successfully.');
        }

        $event->updateFromRequest($request, $request->user());

        $event = $this->calendarService->updateEvent($request->user(), $calendar, $event);

        if ($event === null) {
            return ApiResponse::error('Unable to update event', 500);
        }

        return ApiResponse::success(new EventResource($event), 'Event updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/{instanceId}/events/{eventUri}",
     *     operationId="calendarEventDestroy",
     *     summary="Delete an event or a whole series",
     *     description="Deletes an event permanently; for a recurring event every occurrence goes (use calendarEventOccurrenceDestroy for one). Attached todos and notes are detached, not deleted.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="eventUri",
     *         in="path",
     *         required=true,
     *         description="The event's uri (not its id) from calendarEventIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Event deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="The calendar is shared with the user read-only", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or Event not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=412, description="External calendar: the event was changed on its server; errors: [external_event_changed]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=503, description="External calendar: its server is unavailable; errors: [external_server_unavailable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyEvent(Request $request, int $instanceId, string $eventUri): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $event = $this->calendarService->getEvent($calendar, $eventUri);

        if ($event === null) {
            return ApiResponse::error('Event does not exist', 404);
        }

        if (! $this->calendarService->destroyEvent($request->user(), $calendar, $event)) {
            return ApiResponse::error('Error deleting event', 500);
        }

        $this->attachmentService->deleteAllForEvent($request->user(), (string) $event->id);

        return ApiResponse::success(null, 'Event deleted successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/{instanceId}/events/{eventUri}/occurrence/{occurrenceDate}",
     *     operationId="calendarEventOccurrenceDestroy",
     *     summary="Delete one occurrence of a recurring event",
     *     description="Removes a single occurrence from a recurring series; the rest of the series stays. Fails with 400 on a non-recurring event (use calendarEventDestroy).",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="eventUri",
     *         in="path",
     *         required=true,
     *         description="The event's uri (not its id) from calendarEventIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="occurrenceDate",
     *         in="path",
     *         required=true,
     *         description="The occurrence's original_start_date from calendarEventIndex, e.g. 2026-01-15T10:00:00 (local time); for an all-day series the date is enough.",
     *
     *         @OA\Schema(type="string", format="date", example="2024-01-15")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Occurrence deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Event is not recurring", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="The calendar is shared with the user read-only", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or Event not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=412, description="External calendar: the event was changed on its server; errors: [external_event_changed]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="An event of an external calendar that cannot be read; errors: [external_event_unreadable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=503, description="External calendar: its server is unavailable; errors: [external_server_unavailable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyEventOccurrence(Request $request, int $instanceId, string $eventUri, string $occurrenceDate): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $event = $this->calendarService->getEvent($calendar, $eventUri);

        if ($event === null) {
            return ApiResponse::error('Event does not exist', 404);
        }

        if ($event->recurrenceRule === null) {
            return ApiResponse::error('Event is not recurring', 400);
        }

        $parsedDate = $this->occurrenceDate($request, $occurrenceDate);

        if (! $this->calendarService->destroyEventOccurrence($request->user(), $calendar, $eventUri, $parsedDate)) {
            return ApiResponse::error('Error deleting occurrence', 500);
        }

        return ApiResponse::success(null, 'Occurrence deleted successfully.');
    }

    /**
     * @OA\Put(
     *     path="/calendars/{instanceId}/events/{eventUri}/occurrence/{occurrenceDate}",
     *     operationId="calendarEventOccurrenceUpdate",
     *     summary="Change one occurrence of a recurring event",
     *     description="Changes a single occurrence of a recurring series (time, title, ...); the rest of the series stays. Fails with 400 on a non-recurring event (use calendarEventUpdate). Recurrence fields are ignored, and data is null.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id (id) from calendarIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="eventUri",
     *         in="path",
     *         required=true,
     *         description="The event's uri (not its id) from calendarEventIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="occurrenceDate",
     *         in="path",
     *         required=true,
     *         description="The occurrence's original_start_date from calendarEventIndex, e.g. 2026-01-15T10:00:00 (local time); for an all-day series the date is enough.",
     *
     *         @OA\Schema(type="string", format="date", example="2024-01-15")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "start_date", "end_date", "is_all_day", "calendar_id", "etag"},
     *
     *             @OA\Property(property="title", description="The event title.", type="string", maxLength=255, example="Team Meeting"),
     *             @OA\Property(property="start_date", description="Start, YYYY-MM-DD HH:MM:SS in the user's timezone (from their settings); for an all-day event the date, YYYY-MM-DD.", type="string", format="date-time", example="2024-01-15 10:00:00"),
     *             @OA\Property(property="end_date", description="End, same format as start_date. For an all-day event the last day it covers.", type="string", format="date-time", example="2024-01-15 11:00:00"),
     *             @OA\Property(property="description", description="Free-text description. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Weekly sync meeting"),
     *             @OA\Property(property="location", description="Where it takes place. On update, null or omitted keeps the current one.", type="string", maxLength=255, nullable=true, example="Conference Room A"),
     *             @OA\Property(property="is_all_day", description="true for an event without times.", type="boolean", example=false),
     *             @OA\Property(property="calendar_id", description="The same calendar id as instanceId.", type="integer", example=1),
     *             @OA\Property(property="is_recurring", description="Ignored for a single occurrence.", type="boolean", example=false),
     *             @OA\Property(property="recurrence_rule", description="Ignored for a single occurrence.", type="string", nullable=true, example="FREQ=WEEKLY"),
     *             @OA\Property(property="recurrence_end", description="Ignored for a single occurrence.", type="string", format="date", nullable=true, example="2024-12-31"),
     *             @OA\Property(property="occurrence_start_date", description="Ignored for a single occurrence.", type="string", format="date-time", nullable=true),
     *             @OA\Property(property="etag", description="The event's etag from calendarEventIndex; a stale etag of an external calendar's event fails with 412.", type="string", example="abc123")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Occurrence updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Event is not recurring", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="The calendar is shared with the user read-only", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or Event not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=412, description="External calendar: the event was changed on its server; errors: [external_event_changed]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error (ValidationErrorResponse), or an event of an external calendar that cannot be read (ErrorResponse, errors: [external_event_unreadable])",
     *
     *         @OA\JsonContent(oneOf={@OA\Schema(ref="#/components/schemas/ValidationErrorResponse"), @OA\Schema(ref="#/components/schemas/ErrorResponse")})
     *     ),
     *     @OA\Response(response=503, description="External calendar: its server is unavailable; errors: [external_server_unavailable]", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function updateEventOccurrence(UpdateEventRequest $request, int $instanceId, string $eventUri, string $occurrenceDate): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        $event = $this->calendarService->getEvent($calendar, $eventUri);

        if ($event === null) {
            return ApiResponse::error('Event does not exist', 404);
        }

        if ($event->recurrenceRule === null) {
            return ApiResponse::error('Event is not recurring', 400);
        }

        $parsedDate = $this->occurrenceDate($request, $occurrenceDate);
        $dto = EventDTO::fromRequest($request->validated(), $calendar, $request->user());

        if (! $this->calendarService->updateEventOccurrence($request->user(), $calendar, $eventUri, $parsedDate, $dto)) {
            return ApiResponse::error('Error updating occurrence', 500);
        }

        return ApiResponse::success(null, 'Occurrence updated successfully.');
    }

    /**
     * @OA\Get(
     *     path="/calendars/{instanceId}/share",
     *     operationId="calendarShareIndex",
     *     summary="List who a calendar is shared with",
     *     description="Returns the friends a calendar the user owns is shared with, and whether each accepted.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id from calendarIndex that the user owns (is_shared false, is_external false).",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Sharees retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="user_id", type="string", format="uuid"),
     *                     @OA\Property(property="user_name", type="string"),
     *                     @OA\Property(property="user_email", type="string", format="email"),
     *                     @OA\Property(property="access", type="integer"),
     *                     @OA\Property(property="status", type="string", enum={"pending", "accepted", "declined"})
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="You can only list sharees for calendars you own; external calendars cannot be shared", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listSharees(Request $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        if ($calendar->isShared) {
            return ApiResponse::error('You can only list sharees for calendars you own', 403);
        }

        return ApiResponse::success($this->calendarService->listSharees($calendar), 'Sharees retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/calendars/{instanceId}/share",
     *     operationId="calendarShareStore",
     *     summary="Share a calendar with a friend",
     *     description="Invites a friend to a calendar the user owns; the friend gets a notification and sees it in calendarInviteIndex until they accept. Only friends can be invited.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id from calendarIndex that the user owns (is_shared false, is_external false).",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"friend_id"},
     *
     *             @OA\Property(property="friend_id", description="The friend's user id from friendListFriends.", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar shared successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="You can only share calendars you own; external calendars cannot be shared", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or User not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function shareCalendar(ShareCalendarRequest $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        if ($calendar->isShared) {
            return ApiResponse::error('You can only share calendars you own', 403);
        }

        $recipient = User::find($request->validated('friend_id'));

        if ($recipient === null) {
            return ApiResponse::error('User does not exist', 404);
        }

        $this->calendarService->share($calendar, $request->user(), $recipient);

        return ApiResponse::success(null, 'Calendar shared successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/{instanceId}/share/{userId}",
     *     operationId="calendarShareDestroy",
     *     summary="Stop sharing a calendar with someone",
     *     description="Removes a friend's access to a calendar the user owns, or withdraws the pending invite.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id from calendarIndex that the user owns.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="userId",
     *         in="path",
     *         required=true,
     *         description="The user_id from calendarShareIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Share revoked successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="You can only manage shares for calendars you own; external calendars cannot be shared", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar or User not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function revokeShare(Request $request, int $instanceId, string $userId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        if ($calendar->isShared) {
            return ApiResponse::error('You can only manage shares for calendars you own', 403);
        }

        $recipient = User::find($userId);

        if ($recipient === null) {
            return ApiResponse::error('User does not exist', 404);
        }

        $this->calendarService->revokeShare($request->user(), $calendar, $recipient);

        return ApiResponse::success(null, 'Share revoked successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/calendars/{instanceId}/unsubscribe",
     *     operationId="calendarUnsubscribe",
     *     summary="Leave a calendar shared with the user",
     *     description="Removes a calendar a friend shared with the user from the user's calendars; the owner's calendar and events are kept.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="instanceId",
     *         in="path",
     *         required=true,
     *         description="A calendar id from calendarIndex with is_shared true.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Unsubscribed from calendar successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="You can only unsubscribe from shared calendars", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Calendar not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function unsubscribeFromCalendar(Request $request, int $instanceId): JsonResponse
    {
        $calendar = $this->calendarService->getOrFail($request->user(), $instanceId);

        if (! $calendar->isShared) {
            return ApiResponse::error('You can only unsubscribe from shared calendars', 403);
        }

        $this->calendarService->unsubscribe($request->user(), $calendar);

        return ApiResponse::success(null, 'Unsubscribed from calendar successfully.');
    }

    /**
     * @OA\Get(
     *     path="/calendars/invites",
     *     operationId="calendarInviteIndex",
     *     summary="List pending calendar invites",
     *     description="Returns the calendars friends have invited the user to and that are not yet accepted or declined; share_token identifies the invite.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Calendar invites retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Calendar"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listInvites(Request $request): JsonResponse
    {
        return ApiResponse::success(
            CalendarResource::collection($this->calendarService->listInvites($request->user())),
            'Calendar invites retrieved successfully.'
        );
    }

    /**
     * @OA\Put(
     *     path="/calendars/invites/{token}/accept",
     *     operationId="calendarInviteAccept",
     *     summary="Accept a calendar invite",
     *     description="Accepts a pending invite; the calendar then appears in calendarIndex with is_shared true.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="token",
     *         in="path",
     *         required=true,
     *         description="The share_token from calendarInviteIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Invite accepted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Invite not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function acceptInvite(Request $request, string $token): JsonResponse
    {
        $this->calendarService->acceptInvite($request->user(), $token);

        return ApiResponse::success(null, 'Invite accepted successfully.');
    }

    /**
     * @OA\Put(
     *     path="/calendars/invites/{token}/decline",
     *     operationId="calendarInviteDecline",
     *     summary="Decline a calendar invite",
     *     description="Declines a pending invite; the calendar is not added.",
     *     tags={"Calendars"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="token",
     *         in="path",
     *         required=true,
     *         description="The share_token from calendarInviteIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Invite declined successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Invite not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function declineInvite(Request $request, string $token): JsonResponse
    {
        $this->calendarService->declineInvite($request->user(), $token);

        return ApiResponse::success(null, 'Invite declined successfully.');
    }

    // The frontend sends UTC (toISOString()); all-day slots need the user's local date.
    private function occurrenceDate(Request $request, string $occurrenceDate): \DateTime
    {
        $userTz = new \DateTimeZone($request->user()->settings->timezone);

        return (new \DateTime($occurrenceDate, $userTz))->setTimezone($userTz);
    }

    private function eventListing(EventListingDTO $listing): JsonResponse
    {
        return ApiResponse::success(
            EventResource::collection($listing->events),
            'Calendar events retrieved successfully.',
            meta: [
                'unavailable_calendars' => $listing->unavailableCalendars,
                'credentials_rejected_calendars' => $listing->credentialsRejectedCalendars,
            ]
        );
    }
}
