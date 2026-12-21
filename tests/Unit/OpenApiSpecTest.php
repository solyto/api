<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use L5Swagger\GeneratorFactory;
use OpenApi\Annotations\OpenApi;
use OpenApi\Serializer;

// Must match the drift exactly: a new mismatch fails, and so does fixing a listed one without removing it.
const OPENAPI_KNOWN_DRIFT = [];

const OPENAPI_HTTP_METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

/**
 * Builds the spec the way `php artisan l5-swagger:generate` does, into a temp dir, once per process.
 *
 * @return array{spec: array<string, mixed>, warnings: list<string>}
 */
function buildOpenApiSpec(): array
{
    static $build = null;

    if ($build !== null) {
        return $build;
    }

    $dir = sys_get_temp_dir() . '/openapi-spec-test-' . Str::random(8);
    config(['l5-swagger.defaults.paths.docs' => $dir]);

    // swagger-php reports annotation and validation problems through trigger_error().
    $warnings = [];
    set_error_handler(function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    }, E_USER_WARNING | E_USER_NOTICE);

    try {
        app(GeneratorFactory::class)->make(config('l5-swagger.default'))->generateDocs();

        $json = File::get($dir . '/' . config('l5-swagger.documentations.default.paths.docs_json'));

        /** @var OpenApi $openApi */
        $openApi = (new Serializer())->deserialize($json, OpenApi::class);
        if (! $openApi->validate()) {
            $warnings[] = 'OpenApi::validate() failed.';
        }
    } finally {
        restore_error_handler();
        File::deleteDirectory($dir);
    }

    return $build = ['spec' => json_decode($json, true, flags: JSON_THROW_ON_ERROR), 'warnings' => $warnings];
}

/**
 * @return list<array{method: string, path: string, operation: array<string, mixed>}>
 */
function openApiOperations(): array
{
    $operations = [];

    foreach (buildOpenApiSpec()['spec']['paths'] as $path => $item) {
        foreach ($item as $method => $operation) {
            if (in_array($method, OPENAPI_HTTP_METHODS, true)) {
                $operations[] = ['method' => strtoupper($method), 'path' => $path, 'operation' => $operation];
            }
        }
    }

    return $operations;
}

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
