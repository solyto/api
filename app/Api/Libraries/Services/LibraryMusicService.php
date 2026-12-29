<?php

namespace App\Api\Libraries\Services;

use App\Shared\Pulse\PulseMetrics;
use App\Api\Libraries\DTOs\MusicReleaseDTO;
use App\Api\Libraries\DTOs\SearchResultsDTO;
use App\Api\Libraries\Enums\LibraryRecommendationEnum;
use App\Api\Libraries\Enums\LibraryTypeEnum;
use App\Api\Libraries\Jobs\PruneMusicReleases;
use App\Api\Libraries\Enums\MusicServiceEnum;
use App\Api\Libraries\Models\LibraryMusic;
use App\Api\Libraries\Models\LibraryMusicGenre;
use App\Api\Libraries\Services\External\DeezerService;
use App\Api\Libraries\Services\External\DiscogsService;
use App\Api\Libraries\Services\External\SpotifyService;
use App\Api\Users\Models\User;
use App\Shared\Services\UserCacheService;
use Illuminate\Support\Collection;

class LibraryMusicService
{
    private const string CACHE_KEY = 'music';
    private const string CACHE_KEY_RELEASES        = 'music_releases';
    private const string CACHE_KEY_RECOMMENDATIONS = 'music_recommendations';
    private const int CACHE_TTL                    = 86400;
    private const int CACHE_TTL_RELEASES = 86400;

    public function __construct(
        private readonly LibraryCoverService $coverService,
        private readonly DeezerService $deezerService,
        private readonly DiscogsService $discogsService,
        private readonly SpotifyService $spotifyService,
        private readonly UserCacheService $cache,
        private readonly LibraryRecommender $recommender,
        private readonly LibraryReleases $libraryReleases,
    ) {}

    public function list(User $user): Collection
    {
        return $this->cache->remember(
            [self::CACHE_KEY, $user->id],
            self::CACHE_TTL,
            fn() => LibraryMusic::forUser($user->id)->orderBy('artist', 'asc')->with(['genres'])->get()
        );
    }

    public function find(LibraryMusic $music): LibraryMusic
    {
        $music->load(['genres']);

        return $music;
    }

    public function availableIntegrations(): array
    {
        return collect(MusicServiceEnum::cases())
            ->filter(fn (MusicServiceEnum $service) => $service->isConfigured())
            ->values()
            ->map(fn (MusicServiceEnum $service) => $service->value)
            ->all();
    }

    public function create(User $user, array $data): LibraryMusic
    {
        $data['user_id'] = $user->id;

        if (!empty($data['cover_path'])) {
            $save = $this->coverService->saveCover($data['user_id'], $data['cover_path'], LibraryTypeEnum::MUSIC);
            if ($save) {
                $data['cover_path'] = $save;
            }
        }

        $music = LibraryMusic::create($data);

        if (isset($data['genres'])) {
            $music->genres()->attach($data['genres']);
        }

        $music->load(['user', 'genres']);

        $this->cache->forget([self::CACHE_KEY, $user->id]);

        return $music;
    }

    public function update(LibraryMusic $music, array $data): LibraryMusic
    {
        $oldName = LibraryReleases::firstName($music->artist);
        $wasFavorite = $music->rating >= 4;

        if (!empty($data['cover_path'])) {
            $save = $this->coverService->saveCover($music->user_id, $data['cover_path'], LibraryTypeEnum::MUSIC);
            if ($save) {
                $data['cover_path'] = $save;
            }
        }

        $music->update($data);

        if (array_key_exists('genres', $data)) {
            $music->genres()->sync($data['genres']);
        }

        $music->load(['user', 'genres']);

        $this->cache->forget([self::CACHE_KEY, $music->user_id]);

        if ($wasFavorite && ($music->rating < 4 || LibraryReleases::firstName($music->artist) !== $oldName)) {
            PruneMusicReleases::dispatch($music->user_id, $oldName);
        }

        return $music;
    }

    public function destroy(LibraryMusic $music): void
    {
        $userId = $music->user_id;
        $name = LibraryReleases::firstName($music->artist);
        $music->delete();

        $this->cache->forget([self::CACHE_KEY, $userId]);

        PruneMusicReleases::dispatch($userId, $name);
    }

    public function pruneReleases(string $userId, string $artist): void
    {
        if (in_array($artist, $this->libraryReleases->favoriteMusicArtists($userId), true)) {
            return;
        }

        $releases = $this->cache->get([self::CACHE_KEY_RELEASES, $userId]);

        if ($releases === null) {
            return;
        }

        $remaining = array_values(array_filter($releases, fn (MusicReleaseDTO $release) => $release->getArtist() !== $artist));

        if (count($remaining) !== count($releases)) {
            $this->cache->store([self::CACHE_KEY_RELEASES, $userId], self::CACHE_TTL_RELEASES, $remaining);
        }
    }

    public function recommend(User $user, LibraryRecommendationEnum $type): ?array
    {
        return match ($type) {
            LibraryRecommendationEnum::FAVORITE => $this->recommender->favorite(LibraryTypeEnum::MUSIC, $user),
            LibraryRecommendationEnum::RANDOM => $this->recommender->random(LibraryTypeEnum::MUSIC, $user),
            LibraryRecommendationEnum::UNRATED => $this->recommender->unrated(LibraryTypeEnum::MUSIC, $user),
            LibraryRecommendationEnum::NEW => $this->recommendNew($user),
        };
    }

    private function recommendNew(User $user): ?array
    {
        $stack = $this->cache->get([self::CACHE_KEY_RECOMMENDATIONS, $user->id]) ?? [];

        if (empty($stack)) {
            $result = $this->recommender->new(LibraryTypeEnum::MUSIC, $user);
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
                'music',
                'request',
                fn () => $this->libraryReleases->getMusicReleases($user)
            )
        );
    }

    public function search(MusicServiceEnum $service, string $query): SearchResultsDTO
    {
        return SearchResultsDTO::fromProvider(match ($service) {
            MusicServiceEnum::DEEZER  => $this->deezerService->searchAlbum($query),
            MusicServiceEnum::DISCOGS => $this->discogsService->search($query),
            MusicServiceEnum::SPOTIFY => $this->spotifyService->searchAlbum($query),
        });
    }

    public function import(MusicServiceEnum $service, string $url): ?MusicReleaseDTO
    {
        return match ($service) {
            MusicServiceEnum::DEEZER  => $this->deezerService->importFromUrl($url),
            MusicServiceEnum::DISCOGS => $this->discogsService->importFromUrl($url),
            MusicServiceEnum::SPOTIFY => $this->spotifyService->importFromUrl($url),
        };
    }

    public function listGenres(User $user): Collection
    {
        return LibraryMusicGenre::forUser($user->id)->get();
    }

    public function createGenre(User $user, array $data): LibraryMusicGenre
    {
        $data['user_id'] = $user->id;
        $genre = LibraryMusicGenre::create($data);
        $genre->load(['user']);

        $this->cache->forget([self::CACHE_KEY, $user->id]);

        return $genre;
    }

    public function updateGenre(LibraryMusicGenre $genre, array $data): LibraryMusicGenre
    {
        $userId = $genre->user_id;
        $genre->update($data);
        $genre->load(['user']);

        $this->cache->forget([self::CACHE_KEY, $userId]);

        return $genre;
    }

    public function destroyGenre(LibraryMusicGenre $genre): void
    {
        $userId = $genre->user_id;
        $genre->delete();

        $this->cache->forget([self::CACHE_KEY, $userId]);
    }
}
