<?php

namespace App\Api\Libraries\Services;

use App\Api\Libraries\DTOs\BookReleaseDTO;
use App\Api\Libraries\DTOs\MusicReleaseDTO;
use App\Api\Libraries\Enums\BookServiceEnum;
use App\Api\Libraries\Enums\MusicServiceEnum;
use App\Api\Libraries\Models\LibraryBook;
use App\Api\Libraries\Models\LibraryMovie;
use App\Api\Libraries\Models\LibraryMusic;
use App\Api\Libraries\Services\External\DeezerService;
use App\Api\Libraries\Services\External\HardcoverService;
use App\Api\Libraries\Services\External\SpotifyService;
use App\Api\Libraries\Services\External\TmdbService;
use App\Api\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

class LibraryReleases
{
    public function __construct(
        private readonly DeezerService $deezerService,
        private readonly SpotifyService $spotifyService,
        private readonly HardcoverService $hardcoverService,
        private readonly TmdbService $tmdbService
    ) {}

    public function getMusicReleases(User $user): array
    {
        // SWITCH (deferred decision, see docs/jobs/post_spotify-integration):
        // the Spotify releases path is built and tested but dormant. To serve
        // Spotify releases, replace the call below with getSpotifyMusicReleases()
        // (replace Deezer), merge both arrays (run both), or gate it behind a
        // feature toggle.
        return $this->getDeezerMusicReleases($user);
    }

    private function getDeezerMusicReleases(User $user): array
    {
        $artists = $this->favoriteMusicArtists($user->id);
        $artistIds = [];
        $releases = [];

        foreach ($this->deezerService->searchManyArtists($artists) as $key => $search) {
            if ($search) {
                $artistIds[$key] = $search[0]['id'];
            }
        }

        $releasesByArtistId = $this->deezerService->getNewReleasesForArtists($artistIds);

        foreach ($artistIds as $key => $artistId) {
            $artistReleases = $releasesByArtistId[$artistId];

            if (! $artistReleases) {
                continue;
            }

            foreach ($artistReleases as $release) {
                $releases[] = new MusicReleaseDTO(
                    id: $release['id'],
                    artist: $artists[$key],
                    artistId: $artistId,
                    title: $release['title'],
                    url: $release['link'],
                    cover: $release['cover_big'],
                    provider: MusicServiceEnum::DEEZER->value,
                    releaseDate: Carbon::createFromFormat('Y-m-d', $release['release_date'])
                );
            }
        }

        usort($releases, fn ($a, $b) => $b->getReleaseDate()->timestamp <=> $a->getReleaseDate()->timestamp);

        return $releases;
    }

    /**
     * Dormant Spotify releases path: mirrors getDeezerMusicReleases() but
     * resolves favorite artists via Spotify and maps simplified album objects
     * (string ids, precision-aware release dates) into MusicReleaseDTOs with
     * provider=spotify. Not wired into getMusicReleases() yet.
     */
    public function getSpotifyMusicReleases(User $user): array
    {
        $favorites = LibraryMusic::forUser($user->id)->where('rating', '>=', 4)->get();
        $processedArtists = [];
        $releases = [];

        foreach ($favorites as $favorite) {
            $artist = Str::contains($favorite->artist, ',') ? explode(',', $favorite->artist)[0] : $favorite->artist;

            if (in_array($artist, $processedArtists)) {
                continue;
            }

            $processedArtists[] = $artist;
            $search = $this->spotifyService->searchArtists($artist);

            if (! $search) {
                continue;
            }

            $artistId = $search[0]['id'];
            $artistReleases = $this->spotifyService->getNewReleases($artistId);

            if (! $artistReleases) {
                continue;
            }

            foreach ($artistReleases as $release) {
                $releases[] = new MusicReleaseDTO(
                    id: $release['id'],
                    artist: $artist,
                    artistId: $artistId,
                    title: $release['name'],
                    url: sprintf('https://open.spotify.com/album/%s', $release['id']),
                    cover: $release['images'][0]['url'] ?? null,
                    provider: MusicServiceEnum::SPOTIFY->value,
                    releaseDate: SpotifyService::parseReleaseDate($release['release_date'] ?? null, $release['release_date_precision'] ?? null)
                );
            }
        }

        usort($releases, fn ($a, $b) => $b->getReleaseDate()->timestamp <=> $a->getReleaseDate()->timestamp);

        return $releases;
    }

    public function getBookReleases(User $user): array
    {
        $authors = $this->favoriteBookAuthors($user->id);
        $releases = [];

        $releasesByAuthor = $this->hardcoverService->getNewReleasesForAuthors($authors);

        foreach ($authors as $key => $author) {
            $authorReleases = $releasesByAuthor[$key];

            if (! $authorReleases) {
                continue;
            }

            foreach ($authorReleases as $release) {
                $releases[] = new BookReleaseDTO(
                    title: $release['title'],
                    author: $author,
                    url: HardcoverService::getReleaseUrl($release['slug']),
                    provider: BookServiceEnum::HARDCOVER->value,
                    id: $release['id'],
                    description: $release['description'],
                    authorId: $release['contributions'][0]['author']['id'] ?? null,
                    pageCount: $release['pages'],
                    cover: $release['image']['url'] ?? null,
                    releaseDate: $release['release_date'] ? Carbon::createFromFormat('Y-m-d', $release['release_date']) : null
                );
            }
        }

        usort($releases, fn ($a, $b) => $b->getReleaseDate()->timestamp <=> $a->getReleaseDate()->timestamp);

        return $releases;
    }

    // Releases are looked up for the first name of each 4★+ entry; pruning on delete uses the same rule.
    /** @return array<int, string> */
    public function favoriteBookAuthors(string $userId): array
    {
        return $this->firstNames(LibraryBook::forUser($userId)->where('rating', '>=', 4)->pluck('author')->all());
    }

    /** @return array<int, string> */
    public function favoriteMusicArtists(string $userId): array
    {
        return $this->firstNames(LibraryMusic::forUser($userId)->where('rating', '>=', 4)->pluck('artist')->all());
    }

    public static function firstName(string $names): string
    {
        return Str::contains($names, ',') ? explode(',', $names)[0] : $names;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function firstNames(array $names): array
    {
        return array_values(array_unique(array_map(fn (string $name) => self::firstName($name), $names)));
    }

    public function getMovieReleases(User $user): array
    {
        $favorites = LibraryMovie::forUser($user->id)->where('rating', '>=', 4)->with('genres')->get();

        $genreNames = $favorites
            ->flatMap(fn ($m) => $m->genres->pluck('title'))
            ->unique()
            ->values()
            ->toArray();

        return $this->tmdbService->getReleasesForGenres($genreNames);
    }
}
