<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Enums\LibraryRecommendationEnum;
use App\Api\Libraries\Enums\MusicServiceEnum;
use App\Api\Libraries\Models\LibraryMusic;
use App\Api\Libraries\Requests\Music\StoreLibraryMusicRequest;
use App\Api\Libraries\Requests\Music\UpdateLibraryMusicRequest;
use App\Api\Libraries\Resources\MusicReleaseResource;
use App\Api\Libraries\Resources\MusicSearchResultResource;
use App\Api\Libraries\Resources\LibraryMusicReleaseResource;
use App\Api\Libraries\Resources\LibraryMusicResource;
use App\Api\Libraries\Resources\LibraryRecommendationResource;
use App\Api\Libraries\Services\LibraryMusicService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryMusicController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryMusicService $libraryMusicService) {}

    /**
     * @OA\Get(
     *     path="/libraries/music",
     *     operationId="libraryMusicIndex",
     *     summary="List music releases",
     *     description="Returns all albums and other releases in the user's music library with genres, sorted by artist. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Music list retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryMusic"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryMusicResource::collection($this->libraryMusicService->list($request->user())),
            'Music list retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/music/{music}",
     *     operationId="libraryMusicShow",
     *     summary="Get a music release",
     *     description="Returns one music release from the user's library.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="music",
     *         in="path",
     *         required=true,
     *         description="A music release id from libraryMusicIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Music entry retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMusic")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Music not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryMusic $music): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $music), 403);

        $music = $this->libraryMusicService->find($music);

        return ApiResponse::success(new LibraryMusicResource($music), 'Music entry retrieved successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/music/recommend/{type}",
     *     operationId="libraryMusicRecommend",
     *     summary="Recommend a music release",
     *     description="Picks one music release: random, favorite (rated 4 or 5) or unrated from the user's own library, or new, an AI suggestion of something not in the library based on the user's favorites. 404 when nothing fits.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="type",
     *         in="path",
     *         required=true,
     *         description="random, favorite, unrated or new.",
     *
     *         @OA\Schema(type="string", enum={"random", "favorite", "unrated", "new"})
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recommendation retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryRecommendation")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="No recommendation found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function recommend(Request $request, LibraryRecommendationEnum $type): JsonResponse
    {
        $recommendation = $this->libraryMusicService->recommend($request->user(), $type);

        if (! $recommendation) {
            return ApiResponse::error('No recommendation found.', 404);
        }

        return ApiResponse::success(
            new LibraryRecommendationResource($recommendation),
            'Recommendation retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/music/releases",
     *     operationId="libraryMusicReleaseIndex",
     *     summary="List new releases for the user's favourite artists",
     *     description="Returns recent releases by the artists of the music releases the user rated 4 or 5, looked up in an external database.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Releases retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryMusicRelease"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function releases(Request $request): JsonResponse
    {
        $releases = $this->libraryMusicService->releases($request->user());

        return ApiResponse::success(
            LibraryMusicReleaseResource::collection($releases),
            'Releases retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/music",
     *     operationId="libraryMusicStore",
     *     summary="Add a music release",
     *     description="Adds a music release to the user's library.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "artist"},
     *
     *             @OA\Property(property="title", description="Album title.", type="string", maxLength=255),
     *             @OA\Property(property="artist", description="Artist name.", type="string", maxLength=255),
     *             @OA\Property(property="type", description="Kind of release, free text, e.g. Album or Single.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="format", description="Medium, free text, e.g. Vinyl, CD or Digital.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="condition", description="Condition of a physical copy.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="acquired_where", description="Where the user got it.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="additional_info", description="Free-text notes.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryMusicGenreIndex.", type="array", items={}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Music entry created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMusic")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryMusicRequest $request): JsonResponse
    {
        $music = $this->libraryMusicService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryMusicResource($music), 'Music entry created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/music/{music}",
     *     operationId="libraryMusicUpdate",
     *     summary="Update a music release",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="music",
     *         in="path",
     *         required=true,
     *         description="A music release id from libraryMusicIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="title", description="Album title.", type="string", maxLength=255),
     *             @OA\Property(property="artist", description="Artist name.", type="string", maxLength=255),
     *             @OA\Property(property="type", description="Kind of release, free text, e.g. Album or Single.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="format", description="Medium, free text, e.g. Vinyl, CD or Digital.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="condition", description="Condition of a physical copy.", type="string", maxLength=50, nullable=true),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="acquired_where", description="Where the user got it.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="additional_info", description="Free-text notes.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryMusicGenreIndex; replaces the entry's genres, [] or null removes them.", type="array", items={}, nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Music entry updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryMusic")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryMusicRequest $request, LibraryMusic $music): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $music), 403);

        $music = $this->libraryMusicService->update($music, $request->validated());

        return ApiResponse::success(new LibraryMusicResource($music), 'Music entry updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/music/{music}",
     *     operationId="libraryMusicDestroy",
     *     summary="Delete a music release",
     *     description="Removes a music release from the user's library permanently.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="music",
     *         in="path",
     *         required=true,
     *         description="A music release id from libraryMusicIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Music entry deleted successfully",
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
    public function destroy(Request $request, LibraryMusic $music): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $music), 403);

        $this->libraryMusicService->destroy($music);

        return ApiResponse::success(null, 'Music entry deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/music/search/{service}/{query}",
     *     operationId="libraryMusicSearch",
     *     summary="Search an external database for music releases",
     *     description="Searches Deezer, Discogs or Spotify and returns matches with the data to pre-fill libraryMusicStore. It adds nothing to the library.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *          name="service",
     *          in="path",
     *          required=true,
     *          description="Which external service to use: deezer, discogs or spotify (see libraryMusicIntegrationIndex for the configured ones).",
     *
     *          @OA\Schema(type="string", enum={"deezer", "discogs", "spotify"})
     *      ),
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
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/MusicSearchResult")),
     *             @OA\Property(property="meta", ref="#/components/schemas/LibrarySearchMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function search(Request $request, MusicServiceEnum $service, string $query): JsonResponse
    {
        $search = $this->libraryMusicService->search($service, $query);

        return ApiResponse::success(
            MusicSearchResultResource::collection(collect($search->results)),
            'Search results retrieved successfully.',
            meta: ['unavailable' => $search->unavailable],
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/music/import/{service}",
     *     operationId="libraryMusicImport",
     *     summary="Fetch music release details from a URL",
     *     description="Reads a music release page on an external service and returns its details to pre-fill libraryMusicStore. It adds nothing to the library.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="service",
     *         in="path",
     *         required=true,
     *         description="The service the URL belongs to: deezer, discogs or spotify (see libraryMusicIntegrationIndex for the configured ones).",
     *
     *         @OA\Schema(type="string", enum={"deezer", "discogs", "spotify"})
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", description="URL of the music release page on that service.", type="string", format="uri", example="https://www.deezer.com/en/album/example")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Album imported successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/MusicReleaseImport")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Album not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function import(Request $request, MusicServiceEnum $service): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|url']);

        $album = $this->libraryMusicService->import($service, $data['url']);

        if (!$album) {
            return ApiResponse::error('Album not found.', 404);
        }

        return ApiResponse::success(new MusicReleaseResource($album), 'Album imported successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/music/integrations",
     *     operationId="libraryMusicIntegrationIndex",
     *     summary="List the configured music services",
     *     description="Returns which external music services (deezer, discogs, spotify) this server has configured, i.e. which can be used as service in libraryMusicSearch and libraryMusicImport.",
     *     tags={"Libraries - Music"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Available music integrations retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object", @OA\Property(property="integrations", type="array", @OA\Items(type="string", enum={"deezer", "discogs", "spotify"})))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function integrations(): JsonResponse
    {
        return ApiResponse::success(
            ['integrations' => $this->libraryMusicService->availableIntegrations()],
            'Available music integrations retrieved successfully.'
        );
    }
}
