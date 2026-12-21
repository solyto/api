<?php

use App\Shared\Services\OpenApiSpecService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->docsDir = sys_get_temp_dir() . '/openapi-spec-service-test-' . Str::random(8);
    config(['l5-swagger.defaults.paths.docs' => $this->docsDir]);
});

afterEach(function () {
    File::deleteDirectory($this->docsDir);
});

it('builds the spec on first use when no file exists', function () {
    $service = app(OpenApiSpecService::class);

    $path = $service->path();

    expect($path)->toBe($this->docsDir . '/api-docs.json')
        ->and($service->spec()['info']['title'])->toBe('Solyto API')
        ->and(File::directories($this->docsDir))->toBe([])
        ->and(config('l5-swagger.documentations.default.paths'))->not->toHaveKey('docs');
});

it('serves an existing spec without rebuilding it', function () {
    File::ensureDirectoryExists($this->docsDir);
    File::put($this->docsDir . '/api-docs.json', '{"openapi":"3.0.0","info":{"title":"Prebuilt","version":"1"}}');

    expect(app(OpenApiSpecService::class)->spec()['info']['title'])->toBe('Prebuilt');
});
