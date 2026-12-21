<?php

// The spec is the documentation the MCP tools are generated from: a model picks an operation by its summary and
// description and fills in its parameters from theirs. The audit lists, per operationId, what a model would miss.

// The camelCase prefixes an operationId may start with, per tag: module first, so the MCP tool names group by module.
const OPENAPI_TAG_ID_PREFIXES = [
    'Alerts' => ['alert'],
    'Auth' => ['auth'],
    'Calendars' => ['calendar'],
    'Check-in' => ['checkIn'],
    'Clipboard' => ['clipboard'],
    'Contacts' => ['contact'],
    'Dashboard' => ['dashboard'],
    'Dev Requests' => ['devRequest'],
    'Export' => ['export'],
    'Feeds' => ['feed'],
    'Finances' => ['budget', 'wealth'],
    'Friends' => ['friend'],
    'Goals' => ['goal'],
    'Health' => ['health'],
    'Integrations' => ['integration'],
    'Libraries - Books' => ['libraryBook'],
    'Libraries - Covers' => ['libraryCover'],
    'Libraries - Games' => ['libraryGame'],
    'Libraries - Links' => ['libraryLink'],
    'Libraries - Movies' => ['libraryMovie'],
    'Libraries - Music' => ['libraryMusic'],
    'Libraries - Plants' => ['libraryPlant'],
    'Libraries - Quotes' => ['libraryQuote'],
    'Libraries - Recipes' => ['libraryRecipe'],
    'Notes' => ['note'],
    'Notifications' => ['notification'],
    'Plugins' => ['plugin'],
    'Shortcuts' => ['shortcut'],
    'Statistics' => ['statistics'],
    'Tags' => ['tag'],
    'Telegram' => ['telegram'],
    'Time Tracking' => ['timeTracking'],
    'Todos' => ['todo'],
    'Users' => ['user'],
    'User Settings' => ['userSettings'],
    'Weather' => ['weather'],
    'Widgets' => ['widgets'],
];

// What the MCP generator leaves out, mirrored from the list it will read from config/mcp.php (see the job notes in
// docs/jobs/chrissy_openapi-spec-descriptive-enough-for-llms/implementation.md). Excluded operations skip the
// description audit; their tags and operationIds are still checked.
const OPENAPI_MCP_EXCLUDED_TAGS = [
    'Auth', // login, tokens, passkeys, account deletion
    'Users', // account, password, profile image, admin user list
    'User Settings', // app preferences and onboarding
    'Widgets', // phone widgets with their own tokens
    'Telegram', // bot connection tokens
    'Export', // full data export as a download
    'Health',
    'Plugins', // AI-provider keys and plugin configuration
    'Integrations',
];

// Whole areas by `METHOD /path`, `*` matches anything. A single operation inside an exposed module is excluded with
// `x={"mcp": false}` in its annotation instead.
const OPENAPI_MCP_EXCLUDED_PATHS = [];

// Every gap found in job chrissy (2026-12-21) is fixed. Stays empty: a new gap fails; list one only with a reason.
const OPENAPI_LLM_GAPS = [];

/**
 * Follows a local `#/components/...` reference.
 *
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function openApiResolve(array $schema): array
{
    while (isset($schema['$ref'])) {
        $node = buildOpenApiSpec()['spec'];
        foreach (explode('/', substr($schema['$ref'], 2)) as $segment) {
            $node = $node[$segment];
        }
        $schema = $node;
    }

    return $schema;
}

/**
 * The properties a schema declares itself and through `allOf`, without the envelope's.
 *
 * @param  array<string, mixed>  $schema
 * @return array<string, array<string, mixed>>
 */
function openApiOwnProperties(array $schema): array
{
    $properties = $schema['properties'] ?? [];

    foreach ($schema['allOf'] ?? [] as $part) {
        if (isset($part['$ref']) && str_ends_with($part['$ref'], '/SuccessResponse')) {
            continue;
        }
        $properties += openApiOwnProperties(openApiResolve($part));
    }

    return $properties;
}

/** @param  array<string, mixed>  $operation */
function openApiIsExcludedFromMcp(string $method, string $path, array $operation): bool
{
    if (($operation['x-mcp'] ?? true) === false || array_intersect($operation['tags'] ?? [], OPENAPI_MCP_EXCLUDED_TAGS) !== []) {
        return true;
    }

    foreach (OPENAPI_MCP_EXCLUDED_PATHS as $pattern) {
        if (fnmatch($pattern, $method . ' ' . $path, FNM_NOESCAPE)) {
            return true;
        }
    }

    return false;
}

/** @param  array<string, mixed>  $operation */
function openApiIsSkippedByMcp(array $operation): bool
{
    if (isset($operation['requestBody']['content']['multipart/form-data'])) {
        return true;
    }

    foreach ($operation['responses'] as $status => $response) {
        if (str_starts_with((string) $status, '2') && isset($response['content']) && ! isset($response['content']['application/json'])) {
            return true;
        }
    }

    return false;
}

/**
 * @param  array<string, mixed>  $operation
 * @return list<string>
 */
function openApiTagGaps(array $operation): array
{
    $tags = $operation['tags'] ?? [];
    if (count($tags) !== 1) {
        return ['tags'];
    }

    foreach (OPENAPI_TAG_ID_PREFIXES[$tags[0]] ?? [] as $prefix) {
        if (preg_match('/^' . $prefix . '[A-Z]/', $operation['operationId'])) {
            return [];
        }
    }

    return ['operationId'];
}

/**
 * @param  array<string, mixed>  $operation
 * @return list<string>
 */
function openApiDescriptionGaps(array $operation): array
{
    $gaps = [];

    foreach (['summary', 'description'] as $key) {
        if (trim($operation[$key] ?? '') === '') {
            $gaps[] = $key;
        }
    }

    foreach ($operation['parameters'] ?? [] as $parameter) {
        $parameter = openApiResolve($parameter);
        if (trim($parameter['description'] ?? '') === '') {
            $gaps[] = 'param:' . $parameter['name'];
        }
    }

    if (isset($operation['requestBody']['content']['application/json'])) {
        $schema = openApiResolve($operation['requestBody']['content']['application/json']['schema'] ?? []);
        $properties = openApiOwnProperties($schema);

        if ($properties === []) {
            $gaps[] = 'body';
        }
        foreach ($properties as $name => $property) {
            if (trim(openApiResolve($property)['description'] ?? $property['description'] ?? '') === '') {
                $gaps[] = 'body:' . $name;
            }
        }
    }

    // A success response is the bare envelope (data is null) or declares its data.
    foreach ($operation['responses'] as $status => $response) {
        $schema = $response['content']['application/json']['schema'] ?? null;
        if (! str_starts_with((string) $status, '2') || $schema === null || isset($schema['$ref'])) {
            continue;
        }
        if (! isset(openApiOwnProperties($schema)['data'])) {
            $gaps[] = 'data:' . $status;
        }
    }

    return $gaps;
}

/** @return array<string, list<string>> */
function openApiLlmGaps(): array
{
    $gaps = [];

    foreach (openApiOperations() as $op) {
        $operation = $op['operation'];
        $found = openApiTagGaps($operation);

        if (! openApiIsSkippedByMcp($operation) && ! openApiIsExcludedFromMcp($op['method'], $op['path'], $operation)) {
            $found = [...$found, ...openApiDescriptionGaps($operation)];
        }

        if ($found !== []) {
            $gaps[$operation['operationId']] = $found;
        }
    }

    ksort($gaps);

    return $gaps;
}

it('describes every operation well enough for a model to pick and call it', function () {
    $gaps = openApiLlmGaps();
    $known = OPENAPI_LLM_GAPS;
    ksort($known);

    $changed = [];
    foreach (array_unique([...array_keys($gaps), ...array_keys($known)]) as $id) {
        if (($gaps[$id] ?? []) !== ($known[$id] ?? [])) {
            $changed[] = $id . ': ' . implode(', ', $gaps[$id] ?? ['(none)']) . ' (listed: ' . implode(', ', $known[$id] ?? ['(none)']) . ')';
        }
    }

    expect($changed)->toBe([], "OpenAPI LLM gaps changed:\n" . implode("\n", $changed));
});

it('matches every MCP exclusion to an operation', function () {
    $operations = openApiOperations();
    $unmatched = [];

    foreach (OPENAPI_MCP_EXCLUDED_TAGS as $tag) {
        if (! array_filter($operations, fn (array $op) => in_array($tag, $op['operation']['tags'] ?? [], true))) {
            $unmatched[] = $tag;
        }
    }
    foreach (OPENAPI_MCP_EXCLUDED_PATHS as $pattern) {
        if (! array_filter($operations, fn (array $op) => fnmatch($pattern, $op['method'] . ' ' . $op['path'], FNM_NOESCAPE))) {
            $unmatched[] = $pattern;
        }
    }

    expect($unmatched)->toBe([], 'MCP exclusions without an operation: ' . implode(', ', $unmatched));
});

it('declares every operation tag with a description', function () {
    $declared = [];
    foreach (buildOpenApiSpec()['spec']['tags'] ?? [] as $tag) {
        if (trim($tag['description'] ?? '') !== '') {
            $declared[] = $tag['name'];
        }
    }

    $used = [];
    foreach (openApiOperations() as $op) {
        $used = [...$used, ...$op['operation']['tags'] ?? []];
    }
    $used = array_values(array_unique($used));
    sort($used);
    sort($declared);

    expect($declared)->toBe($used)
        ->and(array_keys(OPENAPI_TAG_ID_PREFIXES))->toEqualCanonicalizing($used);
});

it('only marks operations with x-mcp false', function () {
    $invalid = [];
    foreach (openApiOperations() as $op) {
        if (array_key_exists('x-mcp', $op['operation']) && $op['operation']['x-mcp'] !== false) {
            $invalid[] = $op['operation']['operationId'];
        }
    }

    expect($invalid)->toBe([], 'x-mcp must be false (or absent): ' . implode(', ', $invalid));
});

it('only refers to operationIds that exist', function () {
    $spec = buildOpenApiSpec()['spec'];
    $ids = array_map(fn (array $op) => $op['operation']['operationId'], openApiOperations());
    // Parameter names such as contactUri look like operationIds too.
    $parameters = [];
    foreach (openApiOperations() as $op) {
        foreach ($op['operation']['parameters'] ?? [] as $parameter) {
            $parameters[] = openApiResolve($parameter)['name'];
        }
    }
    $prefixes = implode('|', array_unique(array_merge(...array_values(OPENAPI_TAG_ID_PREFIXES))));

    $texts = [];
    array_walk_recursive($spec['paths'], function ($value, $key) use (&$texts) {
        if (in_array($key, ['summary', 'description'], true) && is_string($value)) {
            $texts[] = $value;
        }
    });
    array_walk_recursive($spec['components']['schemas'], function ($value, $key) use (&$texts) {
        if ($key === 'description' && is_string($value)) {
            $texts[] = $value;
        }
    });

    preg_match_all('/\\b(?:' . $prefixes . ')[A-Z][A-Za-z]+\\b/', implode("\n", $texts), $matches);
    $unknown = array_values(array_unique(array_diff($matches[0], $ids, $parameters)));

    expect($unknown)->toBe([], 'Descriptions refer to unknown operationIds: ' . implode(', ', $unknown));
});
