<?php

namespace App\Api\Libraries\Controllers;

use App\Api\ApiResponse;
use App\Api\HandlesApiAuth;
use App\Api\Libraries\Enums\LibraryRecommendationEnum;
use App\Api\Libraries\Enums\BookServiceEnum;
use App\Api\Libraries\Models\LibraryBook;
use App\Api\Libraries\Requests\Books\StoreLibraryBookRequest;
use App\Api\Libraries\Requests\Books\UpdateLibraryBookRequest;
use App\Api\Libraries\Resources\BookReleaseResource;
use App\Api\Libraries\Resources\BookSearchResultResource;
use App\Api\Libraries\Resources\LibraryBookReleaseResource;
use App\Api\Libraries\Resources\LibraryBookResource;
use App\Api\Libraries\Resources\LibraryRecommendationResource;
use App\Api\Libraries\Services\LibraryBookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryBookController
{
    use HandlesApiAuth;

    public function __construct(private readonly LibraryBookService $libraryBookService) {}

    /**
     * @OA\Get(
     *     path="/libraries/books",
     *     operationId="libraryBookIndex",
     *     summary="List books",
     *     description="Returns all books in the user's library with genres and tags, sorted by author. There is no search or paging; filter the result yourself.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Books retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryBook"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            LibraryBookResource::collection($this->libraryBookService->list($request->user())),
            'Books retrieved successfully.'
        );
    }

    /**
     * @OA\Get(
     *     path="/libraries/books/{book}",
     *     operationId="libraryBookShow",
     *     summary="Get a book",
     *     description="Returns one book from the user's library.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="book",
     *         in="path",
     *         required=true,
     *         description="A book id from libraryBookIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Book retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryBook")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Book not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function show(Request $request, LibraryBook $book): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $book), 403);

        $book = $this->libraryBookService->find($book);

        return ApiResponse::success(new LibraryBookResource($book), 'Book retrieved successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/books/recommend/{type}",
     *     operationId="libraryBookRecommend",
     *     summary="Recommend a book",
     *     description="Picks one book: random, favorite (rated 4 or 5) or unrated from the user's own library, or new, an AI suggestion of something not in the library based on the user's favorites. 404 when nothing fits.",
     *     tags={"Libraries - Books"},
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
        $recommendation = $this->libraryBookService->recommend($request->user(), $type);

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
     *     path="/libraries/books/releases",
     *     operationId="libraryBookReleaseIndex",
     *     summary="List new releases for the user's favourite authors",
     *     description="Returns recent releases by the authors of the books the user rated 4 or 5, looked up in an external database.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Releases retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryBookRelease"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function releases(Request $request): JsonResponse
    {
        $releases = $this->libraryBookService->releases($request->user());

        return ApiResponse::success(
            LibraryBookReleaseResource::collection($releases),
            'Releases retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/books",
     *     operationId="libraryBookStore",
     *     summary="Add a book",
     *     description="Adds a book to the user's library.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"title", "author"},
     *
     *             @OA\Property(property="title", description="Book title.", type="string", maxLength=255),
     *             @OA\Property(property="author", description="Author name(s).", type="string", maxLength=255),
     *             @OA\Property(property="series", description="Series name.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="volume", description="Volume number in the series.", type="integer", nullable=true),
     *             @OA\Property(property="pages", description="Number of pages.", type="integer", nullable=true),
     *             @OA\Property(property="current_page", description="Page the user is on.", type="integer", nullable=true),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="lent_to", description="Who the book is lent to.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="is_where", description="Where the book is kept.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="summary", description="Short summary.", type="string", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryBookGenreIndex.", type="array", @OA\Items(type="integer"), nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex.", type="array", @OA\Items(type="integer"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Book created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryBook")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function store(StoreLibraryBookRequest $request): JsonResponse
    {
        $book = $this->libraryBookService->create($request->user(), $request->validated());

        return ApiResponse::success(new LibraryBookResource($book), 'Book created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/libraries/books/{book}",
     *     operationId="libraryBookUpdate",
     *     summary="Update a book",
     *     description="Changes only the fields sent.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="book",
     *         in="path",
     *         required=true,
     *         description="A book id from libraryBookIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="title", description="Book title.", type="string", maxLength=255),
     *             @OA\Property(property="author", description="Author name(s).", type="string", maxLength=255),
     *             @OA\Property(property="series", description="Series name.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="volume", description="Volume number in the series.", type="integer", nullable=true),
     *             @OA\Property(property="pages", description="Number of pages.", type="integer", nullable=true),
     *             @OA\Property(property="current_page", description="Page the user is on.", type="integer", nullable=true),
     *             @OA\Property(property="rating", description="Rating from 1 to 5.", type="integer", minimum=1, maximum=5, nullable=true),
     *             @OA\Property(property="lent_to", description="Who the book is lent to.", type="string", maxLength=255, nullable=true),
     *             @OA\Property(property="is_where", description="Where the book is kept.", type="string", nullable=true),
     *             @OA\Property(property="cover_path", description="URL of a cover image; it is downloaded and stored by solyto.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="link", description="URL of a page about it.", type="string", format="uri", maxLength=255, nullable=true),
     *             @OA\Property(property="started_at", description="Date started, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="finished_at", description="Date finished, YYYY-MM-DD.", type="string", format="date", nullable=true),
     *             @OA\Property(property="publication_year", description="Year of release, e.g. 2019.", type="integer", nullable=true),
     *             @OA\Property(property="wishlist", description="true for an entry the user wants but does not own yet.", type="boolean", nullable=true),
     *             @OA\Property(property="summary", description="Short summary.", type="string", nullable=true),
     *             @OA\Property(property="genres", description="Genre ids from libraryBookGenreIndex; replaces the entry's genres, [] or null removes them.", type="array", @OA\Items(type="integer"), nullable=true),
     *             @OA\Property(property="tags", description="Tag ids from tagIndex; replaces the entry's tags, [] or null removes them.", type="array", @OA\Items(type="integer"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Book updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/LibraryBook")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=403, description="Unauthorized", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function update(UpdateLibraryBookRequest $request, LibraryBook $book): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $book), 403);

        $book = $this->libraryBookService->update($book, $request->validated());

        return ApiResponse::success(new LibraryBookResource($book), 'Book updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/libraries/books/{book}",
     *     operationId="libraryBookDestroy",
     *     summary="Delete a book",
     *     description="Removes a book from the user's library permanently.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="book",
     *         in="path",
     *         required=true,
     *         description="A book id from libraryBookIndex.",
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Book deleted successfully",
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
    public function destroy(Request $request, LibraryBook $book): JsonResponse
    {
        abort_unless($this->isResourceOwner($request, $book), 403);

        $this->libraryBookService->destroy($book);

        return ApiResponse::success(null, 'Book deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/libraries/books/search/{service}/{query}",
     *     operationId="libraryBookSearch",
     *     summary="Search an external database for books",
     *     description="Searches Hardcover (goodreads returns nothing) and returns matches with the data to pre-fill libraryBookStore. It adds nothing to the library.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="service", description="Which external service to use: hardcover or goodreads.", in="path", required=true, @OA\Schema(type="string", enum={"hardcover", "goodreads"})),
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
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/BookSearchResult")),
     *             @OA\Property(property="meta", ref="#/components/schemas/LibrarySearchMeta")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function search(Request $request, BookServiceEnum $service, string $query): JsonResponse
    {
        $search = $this->libraryBookService->search($service, $query);

        return ApiResponse::success(
            BookSearchResultResource::collection(collect($search->results)),
            'Search results retrieved successfully.',
            meta: ['unavailable' => $search->unavailable],
        );
    }

    /**
     * @OA\Post(
     *     path="/libraries/books/import/{service}",
     *     operationId="libraryBookImport",
     *     summary="Fetch book details from a URL",
     *     description="Reads a book page on an external service and returns its details to pre-fill libraryBookStore. It adds nothing to the library.",
     *     tags={"Libraries - Books"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="service",
     *         in="path",
     *         required=true,
     *         description="The service the URL belongs to: hardcover or goodreads.",
     *
     *         @OA\Schema(type="string", enum={"hardcover", "goodreads"})
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"url"},
     *
     *             @OA\Property(property="url", description="URL of the book page on that service.", type="string", format="uri", example="https://hardcover.app/books/example")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Book imported successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/BookReleaseImport")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Book not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function import(Request $request, BookServiceEnum $service): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|url']);

        $book = $this->libraryBookService->import($service, $data['url']);

        if (!$book) {
            return ApiResponse::error('Book not found.', 404);
        }

        return ApiResponse::success(new BookReleaseResource($book), 'Book imported successfully.');
    }
}
