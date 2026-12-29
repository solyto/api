<?php

namespace App\Api\Libraries\Services;

use App\Shared\Pulse\PulseMetrics;
use App\Api\Libraries\DTOs\BookReleaseDTO;
use App\Api\Libraries\DTOs\SearchResultsDTO;
use App\Api\Libraries\Enums\LibraryRecommendationEnum;
use App\Api\Libraries\Enums\LibraryTypeEnum;
use App\Api\Libraries\Jobs\PruneBookReleases;
use App\Api\Libraries\Enums\BookServiceEnum;
use App\Api\Libraries\Models\LibraryBook;
use App\Api\Libraries\Models\LibraryBookGenre;
use App\Api\Libraries\Services\External\GoodreadsService;
use App\Api\Libraries\Services\External\HardcoverService;
use App\Api\Users\Models\User;
use App\Shared\Services\UserCacheService;
use Illuminate\Support\Collection;

class LibraryBookService
{
    private const string CACHE_KEY = 'books';
    private const string CACHE_KEY_RELEASES        = 'book_releases';
    private const string CACHE_KEY_RECOMMENDATIONS = 'book_recommendations';
    private const int CACHE_TTL                    = 86400;
    private const int CACHE_TTL_RELEASES           = 604800;

    public function __construct(
        private readonly LibraryCoverService $coverService,
        private readonly HardcoverService $hardcoverService,
        private readonly GoodreadsService $goodreadsService,
        private readonly UserCacheService $cache,
        private readonly LibraryRecommender $recommender,
        private readonly LibraryReleases $libraryReleases,
    ) {}

    public function list(User $user): Collection
    {
        return $this->cache->remember(
            [self::CACHE_KEY, $user->id],
            self::CACHE_TTL,
            fn() => LibraryBook::forUser($user->id)->with(['genres', 'tags'])->orderBy('author', 'asc')->get()
        );
    }

    public function find(LibraryBook $book): LibraryBook
    {
        $book->load(['genres', 'tags']);

        return $book;
    }

    public function create(User $user, array $data): LibraryBook
    {
        $data['user_id'] = $user->id;

        if (!empty($data['cover_path'])) {
            $save = $this->coverService->saveCover($data['user_id'], $data['cover_path'], LibraryTypeEnum::BOOK);
            if ($save) {
                $data['cover_path'] = $save;
            }
        }

        $book = LibraryBook::create($data);

        if (isset($data['genres'])) {
            $book->genres()->attach($data['genres']);
        }

        if (isset($data['tags'])) {
            $book->tags()->attach($data['tags']);
        }

        $book->load(['user', 'genres', 'tags']);

        $this->cache->forget([self::CACHE_KEY, $user->id]);

        return $book;
    }

    public function update(LibraryBook $book, array $data): LibraryBook
    {
        $oldName = LibraryReleases::firstName($book->author);
        $wasFavorite = $book->rating >= 4;

        if (!empty($data['cover_path'])) {
            $save = $this->coverService->saveCover($book->user_id, $data['cover_path'], LibraryTypeEnum::BOOK);
            if ($save) {
                $data['cover_path'] = $save;
            }
        }

        $book->update($data);

        if (array_key_exists('genres', $data)) {
            $book->genres()->sync($data['genres']);
        }

        if (array_key_exists('tags', $data)) {
            $book->tags()->sync($data['tags']);
        }

        $book->load(['user', 'genres', 'tags']);

        $this->cache->forget([self::CACHE_KEY, $book->user_id]);

        if ($wasFavorite && ($book->rating < 4 || LibraryReleases::firstName($book->author) !== $oldName)) {
            PruneBookReleases::dispatch($book->user_id, $oldName);
        }

        return $book;
    }

    public function destroy(LibraryBook $book): void
    {
        $userId = $book->user_id;
        $name = LibraryReleases::firstName($book->author);
        $book->delete();

        $this->cache->forget([self::CACHE_KEY, $userId]);

        PruneBookReleases::dispatch($userId, $name);
    }

    public function pruneReleases(string $userId, string $author): void
    {
        if (in_array($author, $this->libraryReleases->favoriteBookAuthors($userId), true)) {
            return;
        }

        $releases = $this->cache->get([self::CACHE_KEY_RELEASES, $userId]);

        if ($releases === null) {
            return;
        }

        $remaining = array_values(array_filter($releases, fn (BookReleaseDTO $release) => $release->getAuthor() !== $author));

        if (count($remaining) !== count($releases)) {
            $this->cache->store([self::CACHE_KEY_RELEASES, $userId], self::CACHE_TTL_RELEASES, $remaining);
        }
    }

    public function recommend(User $user, LibraryRecommendationEnum $type): ?array
    {
        return match ($type) {
            LibraryRecommendationEnum::FAVORITE => $this->recommender->favorite(LibraryTypeEnum::BOOK, $user),
            LibraryRecommendationEnum::RANDOM => $this->recommender->random(LibraryTypeEnum::BOOK, $user),
            LibraryRecommendationEnum::UNRATED => $this->recommender->unrated(LibraryTypeEnum::BOOK, $user),
            LibraryRecommendationEnum::NEW => $this->recommendNew($user),
        };
    }

    private function recommendNew(User $user): ?array
    {
        $stack = $this->cache->get([self::CACHE_KEY_RECOMMENDATIONS, $user->id]) ?? [];

        if (empty($stack)) {
            $result = $this->recommender->new(LibraryTypeEnum::BOOK, $user);
            $stack = $result['recommendations'] ?? [];
        }

        $item = array_shift($stack);

        $this->cache->store([self::CACHE_KEY_RECOMMENDATIONS, $user->id], self::CACHE_TTL, $stack);

        return $item;
    }

    public function releases(User $user): array
    {
        return $this->cache->remember(
            [self::CACHE_KEY_RELEASES, $user->id],
            self::CACHE_TTL_RELEASES,
            fn () => PulseMetrics::timedReleaseLookup(
                'books',
                'request',
                fn () => $this->libraryReleases->getBookReleases($user)
            )
        );
    }

    public function search(BookServiceEnum $service, string $query): SearchResultsDTO
    {
        return SearchResultsDTO::fromProvider(match ($service) {
            BookServiceEnum::HARDCOVER => $this->hardcoverService->searchBooks($query),
            BookServiceEnum::GOODREADS => [],
        });
    }

    public function import(BookServiceEnum $service, string $url): ?BookReleaseDTO
    {
        return match ($service) {
            BookServiceEnum::HARDCOVER  => $this->hardcoverService->importFromUrl($url),
            BookServiceEnum::GOODREADS  => $this->goodreadsService->importFromUrl($url),
        };
    }

    public function listGenres(User $user): Collection
    {
        return LibraryBookGenre::forUser($user->id)->get();
    }

    public function createGenre(User $user, array $data): LibraryBookGenre
    {
        $data['user_id'] = $user->id;
        $genre = LibraryBookGenre::create($data);
        $genre->load(['user']);

        $this->cache->forget([self::CACHE_KEY, $user->id]);

        return $genre;
    }

    public function updateGenre(LibraryBookGenre $genre, array $data): LibraryBookGenre
    {
        $userId = $genre->user_id;
        $genre->update($data);
        $genre->load(['user']);

        $this->cache->forget([self::CACHE_KEY, $userId]);

        return $genre;
    }

    public function destroyGenre(LibraryBookGenre $genre): void
    {
        $userId = $genre->user_id;
        $genre->delete();

        $this->cache->forget([self::CACHE_KEY, $userId]);
    }
}
