<?php

namespace App\Shared\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use L5Swagger\ConfigFactory;
use L5Swagger\GeneratorFactory;

class OpenApiSpecService
{
    public function __construct(
        private readonly ConfigFactory $configs,
        private readonly GeneratorFactory $generators,
    ) {}

    // Built on first use when the deploy did not run `l5-swagger:generate`; a spec left over from an
    // earlier release in a persistent storage/ stays until it is regenerated or deleted.
    public function path(): string
    {
        $paths = $this->configs->documentationConfig()['paths'];
        $path = $paths['docs'] . '/' . $paths['docs_json'];

        if (! File::exists($path)) {
            $this->generate($path);
        }

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    public function spec(): array
    {
        return json_decode(File::get($this->path()), true, flags: JSON_THROW_ON_ERROR);
    }

    // Builds into a sibling temp dir and renames, so a concurrent reader never sees a half-written file.
    private function generate(string $path): void
    {
        $documentation = config('l5-swagger.default');
        $key = "l5-swagger.documentations.{$documentation}.paths";
        $configured = config($key);
        $buildDir = dirname($path) . '/.build-' . Str::random(16);

        File::ensureDirectoryExists(dirname($path));
        config([$key => [...$configured, 'docs' => $buildDir]]);

        try {
            $this->generators->make($documentation)->generateDocs();
            File::move($buildDir . '/' . basename($path), $path);
        } finally {
            config([$key => $configured]);
            File::deleteDirectory($buildDir);
        }
    }
}
