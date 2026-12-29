<?php

use App\Api\Libraries\DTOs\BookReleaseDTO;
use App\Api\Libraries\DTOs\MusicReleaseDTO;
use App\Api\Libraries\Models\LibraryBook;
use App\Api\Libraries\Models\LibraryMusic;
use Illuminate\Support\Facades\Cache;

function bookRelease(string $author, int $id): BookReleaseDTO
{
    return new BookReleaseDTO(title: 'Book '.$id, author: $author, url: 'https://hardcover.app/books/'.$id, provider: 'hardcover', id: $id);
}

function musicRelease(string $artist, int $id): MusicReleaseDTO
{
    return new MusicReleaseDTO(id: $id, artist: $artist, artistId: $id, title: 'Album '.$id, url: 'https://deezer.com/album/'.$id, cover: null, provider: 'deezer');
}

function cachedReleaseIds(string $key): ?array
{
    $releases = Cache::store('user_data')->get($key);

    return $releases === null ? null : array_map(fn ($release) => $release->getId(), $releases);
}

describe('Pruning book releases on delete', function () {
    beforeEach(function () {
        $this->user = makeUser();
        $this->key = 'book_releases_'.$this->user->id;
    });

    it('removes the releases of an author whose last 4★+ book is deleted', function () {
        $book = LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Ursula K. Le Guin, Someone Else']);
        LibraryBook::factory()->forUser($this->user)->create(['rating' => 4, 'author' => 'Terry Pratchett']);
        Cache::store('user_data')->put($this->key, [bookRelease('Ursula K. Le Guin', 1), bookRelease('Terry Pratchett', 2)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/books/'.$book->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('keeps the releases while another 4★+ book by the author remains', function () {
        $book = LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Terry Pratchett']);
        LibraryBook::factory()->forUser($this->user)->create(['rating' => 4, 'author' => 'Terry Pratchett']);
        Cache::store('user_data')->put($this->key, [bookRelease('Terry Pratchett', 1)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/books/'.$book->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1]);
    });

    it('changes nothing when a book below 4★ is deleted', function () {
        $book = LibraryBook::factory()->forUser($this->user)->create(['rating' => 2, 'author' => 'Terry Pratchett']);
        LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Terry Pratchett']);
        Cache::store('user_data')->put($this->key, [bookRelease('Terry Pratchett', 1)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/books/'.$book->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1]);
    });

    it('leaves a missing releases cache missing', function () {
        $book = LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Terry Pratchett']);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/books/'.$book->id)->assertStatus(200);

        expect(Cache::store('user_data')->has($this->key))->toBeFalse();
    });
});

describe('Pruning music releases on delete', function () {
    beforeEach(function () {
        $this->user = makeUser();
        $this->key = 'music_releases_'.$this->user->id;
    });

    it('removes the releases of an artist whose last 4★+ entry is deleted', function () {
        $music = LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Radiohead, Someone Else']);
        LibraryMusic::factory()->forUser($this->user)->create(['rating' => 4, 'artist' => 'Björk']);
        Cache::store('user_data')->put($this->key, [musicRelease('Radiohead', 1), musicRelease('Björk', 2)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/music/'.$music->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('keeps the releases while another 4★+ entry by the artist remains', function () {
        $music = LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Radiohead']);
        LibraryMusic::factory()->forUser($this->user)->create(['rating' => 4, 'artist' => 'Radiohead']);
        Cache::store('user_data')->put($this->key, [musicRelease('Radiohead', 1)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/music/'.$music->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1]);
    });

    it('changes nothing when an entry below 4★ is deleted', function () {
        $music = LibraryMusic::factory()->forUser($this->user)->create(['rating' => 2, 'artist' => 'Radiohead']);
        LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Radiohead']);
        Cache::store('user_data')->put($this->key, [musicRelease('Radiohead', 1)], 3600);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/music/'.$music->id)->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1]);
    });

    it('leaves a missing releases cache missing', function () {
        $music = LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Radiohead']);

        $this->actingAs($this->user, 'sanctum')->deleteJson('/api/v1/libraries/music/'.$music->id)->assertStatus(200);

        expect(Cache::store('user_data')->has($this->key))->toBeFalse();
    });
});

describe('Pruning book releases on update', function () {
    beforeEach(function () {
        $this->user = makeUser();
        $this->key = 'book_releases_'.$this->user->id;
        Cache::store('user_data')->put($this->key, [bookRelease('Ursula K. Le Guin', 1), bookRelease('Terry Pratchett', 2)], 3600);
        LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Terry Pratchett']);
        $this->entry = LibraryBook::factory()->forUser($this->user)->create(['rating' => 5, 'author' => 'Ursula K. Le Guin']);
    });

    it('removes the releases when the book drops below 4★', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/books/'.$this->entry->id, ['rating' => 3])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('removes the old releases when the author changes', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/books/'.$this->entry->id, ['author' => 'Someone New'])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('keeps the releases when the book still qualifies', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/books/'.$this->entry->id, ['rating' => 4, 'author' => 'Ursula K. Le Guin, Someone Else'])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1, 2]);
    });
});

describe('Pruning music releases on update', function () {
    beforeEach(function () {
        $this->user = makeUser();
        $this->key = 'music_releases_'.$this->user->id;
        Cache::store('user_data')->put($this->key, [musicRelease('Radiohead', 1), musicRelease('Björk', 2)], 3600);
        LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Björk']);
        $this->entry = LibraryMusic::factory()->forUser($this->user)->create(['rating' => 5, 'artist' => 'Radiohead']);
    });

    it('removes the releases when the entry drops below 4★', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/music/'.$this->entry->id, ['rating' => 3])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('removes the old releases when the artist changes', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/music/'.$this->entry->id, ['artist' => 'Someone New'])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([2]);
    });

    it('keeps the releases when the entry still qualifies', function () {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/v1/libraries/music/'.$this->entry->id, ['rating' => 4, 'artist' => 'Radiohead, Someone Else'])->assertStatus(200);

        expect(cachedReleaseIds($this->key))->toBe([1, 2]);
    });
});
