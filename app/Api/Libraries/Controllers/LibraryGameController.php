<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Enums\GameServiceEnum;
use App\Api\Libraries\Models\LibraryGame;
use App\Api\Libraries\Requests\Games\StoreLibraryGameRequest;
use App\Api\Libraries\Requests\Games\UpdateLibraryGameRequest;
use App\Api\Libraries\Resources\GameReleaseResource;
use App\Api\Libraries\Resources\GameSearchResultResource;
use App\Api\Libraries\Resources\LibraryGameResource;
use App\Api\Libraries\Services\LibraryGameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryGameController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryGameService $libraryGameService) {}

    /**
     * @OA\Get(
     *     path="/libraries/games",
     *     operationId="libraryGameIndex",
     *     summary="List games",
     *     description="Returns all video and board games in the user's library with genres and tags, sorted by title. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Games retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryGame"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryGameResource::collection($this->libraryGameService->list($request->user())),
            'Games retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/games/{game}",
     *     operationId="libraryGameShow",
     *     summary="Get a game",
     *     description="Returns one game from the user's library.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="game",
     *         in="path",
     *         required=true,
     *         description="A game id from libraryGameIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Game retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryGame")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Game not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryGame $game): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $game), 403);

        $game = $this->libraryGameService->find($game);

        return ApiResponse::success(new LibraryGameResource($game), 'Game retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/games",
     *     operationId="libraryGameStore",
     *     summary="Add a game",
     *     description="Adds a game to the user's library.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "platform"},
     *
     *             @OA\Property(property="title", description="Game title.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="platform", description="pc, playstation, xbox, nintendo, mobile, boardgame or other.", type="string", enum={"pc", "playstation", "xbox", "nintendo", "mobile", "boardgame", "other"}),
     *             @OA\Property(property="developer", description="Developer studio.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="publisher", description="Publisher.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="playtime_hours", description="Hours played.", type="integer", minimum=0, nullable=true),
     *             @OA\Property(property="completed", description="Whether the user finished the game.", type="boolean", nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryGameGenreIndex.", type="array", @OA\Items(type="integer"), nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex.", type="array", @OA\Items(type="string"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Game created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryGame")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryGameRequest $request): JsonResponse
    {
        $game = $this->libraryGameService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryGameResource($game), 'Game created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/games/{game}",
     *     operationId="libraryGameUpdate",
     *     summary="Update a game",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="game",
     *         in="path",
     *         required=true,
     *         description="A game id from libraryGameIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="title", description="Game title.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="platform", description="pc, playstation, xbox, nintendo, mobile, boardgame or other.", type="string", enum={"pc", "playstation", "xbox", "nintendo", "mobile", "boardgame", "other"}),
     *             @OA\Property(property="developer", description="Developer studio.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="publisher", description="Publisher.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="playtime_hours", description="Hours played.", type="integer", minimum=0, nullable=true),
     *             @OA\Property(property="completed", description="Whether the user finished the game.", type="boolean", nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryGameGenreIndex; replaces the entry's genres, [] or null removes them.", type="array", @OA\Items(type="integer"), nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex; replaces the entry's tags, [] or null removes them.", type="array", @OA\Items(type="string"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Game updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryGame")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryGameRequest $request, LibraryGame $game): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $game), 403);

        $game = $this->libraryGameService->update($game, $request->validated());

        return ApiResponse::success(new LibraryGameResource($game), 'Game updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/games/{game}",
     *     operationId="libraryGameDestroy",
     *     summary="Delete a game",
     *     description="Removes a game from the user's library permanently.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="game",
     *         in="path",
     *         required=true,
     *         description="A game id from libraryGameIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Game deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroy(Request $request, LibraryGame $game): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $game), 403);

        $this->libraryGameService->destroy($game);

        return ApiResponse::success(null, 'Game deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/games/search/{service}/{query}",
     *     operationId="libraryGameSearch",
     *     summary="Search an external database for games",
     *     description="Searches Steam or BoardGameGeek and returns matches with the data to pre-fill libraryGameStore. It adds nothing to the library.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="service",
     *         in="path",
     *         required=true,
     *         description="Which external service to use: steam or bgg (BoardGameGeek).",
     *
     *         @OA\Schema(type="string", enum={"steam", "bgg"})
     *     ),
     *
     *     @OA\Parameter(
     *         name="query",
     *         in="path",
     *         required=true,
     *         description="Search text, e.g. a title.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Search results retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/GameSearchResult")),
     *             @OA\Property(property="meta", ref="#/components/schemas/LibrarySearchMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function search(Request $request, GameServiceEnum $service, string $query): JsonResponse
    {
        $search = $this->libraryGameService->search($service, $query);

        return ApiResponse::success(
            GameSearchResultResource::collection(collect($search->results)),
            'Search results retrieved successfully.',
            meta: ['unavailable' => $search->unavailable],
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/games/import/{service}",
     *     operationId="libraryGameImport",
     *     summary="Fetch game details from a URL",
     *     description="Reads a game page on an external service and returns its details to pre-fill libraryGameStore. It adds nothing to the library.",
     *     tags={"Libraries - Games"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *          name="service",
     *          in="path",
     *          required=true,
     *          description="The service the URL belongs to: steam or bgg (BoardGameGeek).",
     *
     *          @OA\Schema(type="string", enum={"steam", "bgg"})
     *      ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", description="URL of the game page on that service.", type="string", format="uri", example="https://boardgamegeek.com/boardgame/example")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Game imported successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/GameReleaseImport")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Game not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function import(Request $request, GameServiceEnum $service): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|url']);

        $game = $this->libraryGameService->import($service, $data['url']);

        if (!$game) {
            return ApiResponse::error('Game not found.', 404);
        }

        return ApiResponse::success(new GameReleaseResource($game), 'Game imported successfully.');
    }
}
