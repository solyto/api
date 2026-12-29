<?php

namespace App\Api\Libraries\Jobs;

use App\Api\Libraries\Services\LibraryMusicService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class PruneMusicReleases implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public readonly string $userId,
        public readonly string $artist,
    ) {}

    public function handle(LibraryMusicService $libraryMusicService): void
    {
        $libraryMusicService->pruneReleases($this->userId, $this->artist);
    }
}
