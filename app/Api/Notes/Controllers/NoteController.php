<?php

namespace App\Api\Notes\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Notes\Models\Note;
use App\Api\Notes\Requests\ListJournalMarksRequest;
use App\Api\Notes\Requests\StoreNoteRequest;
use App\Api\Notes\Requests\UpdateNoteRequest;
use App\Api\Notes\Resources\NoteBacklinkResource;
use App\Api\Notes\Resources\NoteResource;
use App\Api\Notes\Services\NoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NoteController
{
    use HandlesApiAuth;

    public function __construct(private readonly NoteService $noteService) {}

    /**
     * @OA\Get(
     *     path="/notes",
     *     operationId="noteIndex",
     *     summary="List all visible notes",
     *     description="Returns every note of the user with full content and tags, sorted by title, except notes in hidden categories and the journal (see noteHidden). There is no search or paging; filter the result yourself.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notes retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Note"))
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->noteService->list($request->user()),
            'Notes retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/notes/hidden",
     *     operationId="noteHidden",
     *     summary="List notes in hidden categories and the journal",
     *     description="Returns the notes noteIndex leaves out: those in a category from noteCategoryHidden (hidden categories, the journal, and their subcategories), with full content and tags, sorted by title. Only use it when the user asks for hidden notes or journal entries.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Hidden notes retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Note"))
     *         )
     *     )
     * )
     */
    public function hidden(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->noteService->listHidden($request->user()),
            'Hidden notes retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/notes/newest",
     *     operationId="noteNewest",
     *     summary="List the 5 newest notes",
     *     description="Returns the 5 most recently created visible notes, newest first, without tags. Use noteRecent for the most recently edited ones.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notes retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Note"))
     *         )
     *     )
     * )
     */
    public function newest(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->noteService->newest($request->user()),
            'Notes retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/notes/recent",
     *     operationId="noteRecent",
     *     summary="List the 5 most recently changed notes",
     *     description="Returns the 5 visible notes edited (or created) most recently, latest first, without tags. Use noteNewest for the most recently created ones.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notes retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Note"))
     *         )
     *     )
     * )
     */
    public function recent(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->noteService->recent($request->user()),
            'Notes retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/notes/journal/marks",
     *     operationId="noteJournalMarks",
     *     summary="List dates with a journal entry",
     *     description="Returns the dates between from and to (inclusive, at most 366 days apart) that have a journal entry. A journal entry is a note titled YYYY-MM-DD in the journal, the system category in noteCategoryHidden; read entries with noteHidden.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="from", in="query", required=true, description="First date, YYYY-MM-DD.", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=true, description="Last date, YYYY-MM-DD; not before from and at most 366 days after it.", @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Journal marks retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", description="Dates in ascending order", @OA\Items(type="string", format="date"))
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function journalMarks(ListJournalMarksRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return ApiResponse::success(
            $this->noteService->journalMarks($request->user(), $validated['from'], $validated['to']),
            'Journal marks retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/notes/{note}",
     *     operationId="noteShow",
     *     summary="Get a note",
     *     description="Returns one note with its full content, hidden or not.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="note",
     *         in="path",
     *         description="A note id from noteIndex, noteHidden, noteNewest or noteRecent.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Note retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Note")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Note not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, Note $note): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $note), 403);

        return ApiResponse::success(new NoteResource($note), 'Note retrieved successfully.');
    }

    /**
     * @OA\Get(
     *     path="/notes/{note}/backlinks",
     *     operationId="noteBacklinks",
     *     summary="List the notes that link to a note",
     *     description="Returns id and title of every visible note whose content links to this note (a link to /notes/{id}), sorted by title.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="note",
     *         in="path",
     *         description="A note id from noteIndex.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Backlinks retrieved successfully, sorted by title; notes in hidden categories are left out",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/NoteBacklink"))
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function backlinks(Request $request, Note $note): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $note), 403);

        return ApiResponse::success(
            NoteBacklinkResource::collection($this->noteService->backlinks($note)),
            'Backlinks retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/notes",
     *     operationId="noteStore",
     *     summary="Create a note",
     *     description="Creates a note. Links in the content to /notes/{id} of the user's other notes become backlinks. To write a journal entry, title it YYYY-MM-DD and put it in the journal category.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title"},
     *
     *             @OA\Property(property="title", type="string", description="The note's title."),
     *             @OA\Property(property="content", type="string", nullable=true, description="The note's body as HTML, e.g. <p>Text</p>."),
     *             @OA\Property(property="category_id", type="integer", nullable=true, description="A category id from noteCategoryIndex or noteCategoryHidden; null leaves the note uncategorised."),
     *             @OA\Property(property="tags", type="array", @OA\Items(type="integer"), nullable=true, description="Tag ids from tagIndex.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Note created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Note")
     *         )
     *     ),
     *
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreNoteRequest $request): JsonResponse
    {
        $note = $this->noteService->create($request->user(), $request->validated());

        return ApiResponse::success(new NoteResource($note), 'Note created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/notes/{note}",
     *     operationId="noteUpdate",
     *     summary="Update a note",
     *     description="Changes only the fields sent. content replaces the whole body (there is no append), and tags replaces all of the note's tags.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="note",
     *         in="path",
     *         description="A note id from noteIndex or noteHidden.",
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
     *             @OA\Property(property="title", type="string", description="The note's title; cannot be empty."),
     *             @OA\Property(property="content", type="string", description="The note's whole new body as HTML."),
     *             @OA\Property(property="category_id", type="integer", nullable=true, description="A category id from noteCategoryIndex or noteCategoryHidden; null removes the category."),
     *             @OA\Property(property="tags", type="array", @OA\Items(type="integer"), nullable=true, description="Tag ids from tagIndex. Replaces all of the note's tags; an empty array or null removes them."),
     *             @OA\Property(property="is_favorite", type="boolean", description="Marks the note as a favorite.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Note updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Note")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateNoteRequest $request, Note $note): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $note), 403);

        $note = $this->noteService->update($note, $request->validated());

        return ApiResponse::success(new NoteResource($note), 'Note updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/notes/{note}",
     *     operationId="noteDestroy",
     *     summary="Delete a note",
     *     description="Deletes a note permanently.",
     *     tags={"Notes"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="note",
     *         in="path",
     *         description="A note id from noteIndex or noteHidden.",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Note deleted successfully",
     *
     *         @OA\JsonContent(ref="#/components/schemas/SuccessResponse")
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, Note $note): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $note), 403);

        $this->noteService->destroy($note);

        return ApiResponse::success(null, 'Note deleted successfully.');
    }
}
