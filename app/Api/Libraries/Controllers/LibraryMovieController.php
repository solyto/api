<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Enums\MovieServiceEnum;
use App\Api\Libraries\Models\LibraryMovie;
use App\Api\Libraries\Requests\Movies\StoreLibraryMovieRequest;
use App\Api\Libraries\Requests\Movies\UpdateLibraryMovieRequest;
use App\Api\Libraries\Resources\MovieReleaseResource;
use App\Api\Libraries\Resources\MovieSearchResultResource;
use App\Api\Libraries\Resources\LibraryMovieReleaseResource;
use App\Api\Libraries\Resources\LibraryMovieResource;
use App\Api\Libraries\Services\LibraryMovieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryMovieController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryMovieService $libraryMovieService) {}

    /**
     * @OA\Get(
     *     path="/libraries/movies",
     *     operationId="libraryMovieIndex",
     *     summary="List movies and series",
     *     description="Returns all movies and series in the user's library with genres and tags, sorted by title. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Movies retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryMovie"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryMovieResource::collection($this->libraryMovieService->list($request->user())),
            'Movies retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/movies/{movie}",
     *     operationId="libraryMovieShow",
     *     summary="Get a movie or series",
     *     description="Returns one movie or series from the user's library.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="movie",
     *         in="path",
     *         required=true,
     *         description="A movie or series id from libraryMovieIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Movie retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMovie")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Movie not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryMovie $movie): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $movie), 403);

        $movie = $this->libraryMovieService->find($movie);

        return ApiResponse::success(new LibraryMovieResource($movie), 'Movie retrieved successfully.');
    }

    /**
     * @OA\Post(
     *     path="/libraries/movies",
     *     operationId="libraryMovieStore",
     *     summary="Add a movie or series",
     *     description="Adds a movie or series to the user's library.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "category"},
     *
     *             @OA\Property(property="title", description="Title.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started watching, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished watching, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="category", description="movie or series; needed when adding.", type="string", enum={"movie", "series"}),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryMovieGenreIndex.", type="array", items={}, nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex.", type="array", items={}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Movie created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMovie")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryMovieRequest $request): JsonResponse
    {
        $movie = $this->libraryMovieService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryMovieResource($movie), 'Movie created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/movies/{movie}",
     *     operationId="libraryMovieUpdate",
     *     summary="Update a movie or series",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="movie",
     *         in="path",
     *         required=true,
     *         description="A movie or series id from libraryMovieIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", description="Title.", type="string", maxLength=255),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started watching, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished watching, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="category", description="movie or series.", type="string", enum={"movie", "series"}),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryMovieGenreIndex; replaces the entry's genres, [] or null removes them.", type="array", items={}, nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex; replaces the entry's tags, [] or null removes them.", type="array", items={}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Movie updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMovie")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryMovieRequest $request, LibraryMovie $movie): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $movie), 403);

        $movie = $this->libraryMovieService->update($movie, $request->validated());

        return ApiResponse::success(new LibraryMovieResource($movie), 'Movie updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/movies/{movie}",
     *     operationId="libraryMovieDestroy",
     *     summary="Delete a movie or series",
     *     description="Removes a movie or series from the user's library permanently.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="movie",
     *         in="path",
     *         required=true,
     *         description="A movie or series id from libraryMovieIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Movie deleted successfully",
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
    public function destroy(Request $request, LibraryMovie $movie): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $movie), 403);

        $this->libraryMovieService->destroy($movie);

        return ApiResponse::success(null, 'Movie deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/movies/releases",
     *     operationId="libraryMovieReleaseIndex",
     *     summary="List new releases in the user's favourite genres",
     *     description="Returns recent movie releases from TMDB in the genres of the movies and series the user rated 4 or 5.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Releases retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryMovieRelease"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function releases(Request $request): JsonResponse
    {
        $releases = $this->libraryMovieService->releases($request->user());

        return ApiResponse::success(
            LibraryMovieReleaseResource::collection($releases),
            'Releases retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/movies/{movie}/trailers",
     *     operationId="libraryMovieTrailerIndex",
     *     summary="List trailers of a movie or series",
     *     description="Returns the YouTube trailers an external movie database lists for this library entry.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="movie",
     *         in="path",
     *         required=true,
     *         description="A movie id from libraryMovieIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Trailers retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(
     *                 @OA\Property(property="key", type="string"),
     *                 @OA\Property(property="name", type="string")
     *             ))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function trailers(Request $request, LibraryMovie $movie): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $movie), 403);

        $trailers = $this->libraryMovieService->trailers($movie);

        return ApiResponse::success(
            collect($trailers)->map(fn($t) => ['key' => $t['key'], 'name' => $t['name']])->values(),
            'Trailers retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/movies/import/{service}",
     *     operationId="libraryMovieImport",
     *     summary="Fetch movie or series details from a URL",
     *     description="Reads a movie or series page on an external service and returns its details to pre-fill libraryMovieStore. It adds nothing to the library.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="service",
     *         in="path",
     *         required=true,
     *         description="The service the URL belongs to: tmdb or imdb.",
     *
     *         @OA\Schema(type="string", enum={"imdb", "tmdb"})
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", description="URL of the movie or series page on that service.", type="string", format="uri", example="https://www.imdb.com/title/tt1234567")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Movie imported successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/MovieReleaseImport")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Movie not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function import(Request $request, MovieServiceEnum $service): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|url']);

        $movie = $this->libraryMovieService->import($service, $data['url']);

        if (! $movie) {
            return ApiResponse::error('Movie not found.', 404);
        }

        return ApiResponse::success(new MovieReleaseResource($movie), 'Movie imported successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/movies/search/{service}/{title}",
     *     operationId="libraryMovieSearch",
     *     summary="Search an external database for movies and series",
     *     description="Searches TMDB and returns matches with the data to pre-fill libraryMovieStore. It adds nothing to the library.",
     *     tags={"Libraries - Movies"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *          name="service",
     *          in="path",
     *          required=true,
     *          description="Which external service to use: tmdb.",
     *
     *          @OA\Schema(type="string", enum={"tmdb"})
     *      ),
     *
     *     @OA\Parameter(
     *         name="title",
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
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/MovieSearchResult")),
     *             @OA\Property(property="meta", ref="#/components/schemas/LibrarySearchMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function search(Request $request, MovieServiceEnum $service, string $query): JsonResponse
    {
        $search = $this->libraryMovieService->search($service, $query);

        return ApiResponse::success(
            MovieSearchResultResource::collection(collect($search->results)),
            'Search results retrieved successfully.',
            meta: ['unavailable' => $search->unavailable],
        );
    }
}
