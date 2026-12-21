<?php

use Illuminate\Support\Facades\Route;

// Must match the drift exactly: a new mismatch fails, and so does fixing a listed one without removing it.
const OPENAPI_KNOWN_DRIFT = [];

it('builds a valid spec through L5-Swagger without warnings', function () {
    $build = buildOpenApiSpec();

    expect($build['warnings'])->toBe([])
        ->and($build['spec']['info']['title'])->toBe('Solyto API')
        ->and(openApiOperations())->not->toBeEmpty();
});

it('gives every operation a unique operationId', function () {
    $ids = [];
    $missing = [];

    foreach (openApiOperations() as $op) {
        $id = $op['operation']['operationId'] ?? null;
        if (! is_string($id) || $id === '') {
            $missing[] = $op['method'] . ' ' . $op['path'];

            continue;
        }
        $ids[] = $id;
    }

    $duplicates = array_keys(array_filter(array_count_values($ids), fn (int $count) => $count > 1));

    expect($missing)->toBe([], 'Operations without operationId: ' . implode(', ', $missing))
        ->and($duplicates)->toBe([], 'Duplicate operationIds: ' . implode(', ', $duplicates));
});

it('documents a route for every OpenAPI path operation', function () {
    $spec = buildOpenApiSpec()['spec'];

    // Operation paths are relative to the server URL (`/api/v1`), so the
    // Laravel route URI is the server URL plus the operation path.
    expect($spec['servers'][0]['url'])->toBe('/api/v1');

    $routes = Route::getRoutes()->getRoutes();
    $drift = [];

    foreach (openApiOperations() as $op) {
        $pathUri = 'api/v1/' . ltrim($op['path'], '/');

        $matched = false;
        foreach ($routes as $route) {
            if ($route->uri === $pathUri && in_array($op['method'], $route->methods(), true)) {
                $matched = true;
                break;
            }
        }

        if (! $matched) {
            $drift[] = $op['method'] . ' ' . $pathUri;
        }
    }

    sort($drift);
    $known = OPENAPI_KNOWN_DRIFT;
    sort($known);

    expect($drift)->toBe($known, 'OpenAPI drift changed: ' . implode(', ', array_diff($drift, $known)));
});

// Routes under /api/v1 that stay out of the spec on purpose; a listed route that is documented or gone fails too.
const OPENAPI_UNDOCUMENTED_ROUTES = [
    'OPTIONS api/v1/libraries/covers/{type}/{fileName}', // CORS preflight for cover images, not an API action
];

it('documents an operation for every /api/v1 route', function () {
    $documented = array_map(fn (array $op) => $op['method'] . ' api/v1/' . ltrim($op['path'], '/'), openApiOperations());

    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->uri !== 'api/v1' && ! str_starts_with($route->uri, 'api/v1/')) {
            continue;
        }

        // Laravel adds HEAD to every GET, and an update route answers PUT and PATCH; the spec documents GET and PUT.
        $aliases = in_array('PUT', $route->methods(), true) ? ['HEAD', 'PATCH'] : ['HEAD'];

        foreach (array_diff($route->methods(), $aliases) as $method) {
            $routes[] = $method . ' ' . $route->uri;
        }
    }

    $undocumented = array_values(array_diff($routes, $documented));
    sort($undocumented);
    $known = OPENAPI_UNDOCUMENTED_ROUTES;
    sort($known);

    expect($undocumented)->toBe($known, 'Undocumented /api/v1 routes changed: ' . implode(', ', array_merge(array_diff($undocumented, $known), array_diff($known, $undocumented))));
});
