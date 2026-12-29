<?php

namespace App\Api\Libraries\Jobs;

use App\Api\Libraries\Services\LibraryBookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class PruneBookReleases implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public readonly string $userId,
        public readonly string $author,
    ) {}

    public function handle(LibraryBookService $libraryBookService): void
    {
        $libraryBookService->pruneReleases($this->userId, $this->author);
    }
}
