<?php

use App\Api\Users\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Must match the drift exactly: a new mismatch fails, and so does fixing a listed one without removing it.
const OPENAPI_REQUEST_DRIFT = [
    'authPasskeyUpdate' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'authRevokeToken' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'calendarEventNoteAttachmentStore' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'calendarEventTodoAttachmentStore' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'calendarReorder' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'exportStore' => ['no FormRequest'], // checks features by hand in the controller, no FormRequest to compare
    'feedItemIndex' => ['query extra offset,limit'], // offset and limit are read with $request->query() in the controller, not validated by ListFeedItemsRequest
    'feedTest' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'libraryBookImport' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'libraryGameImport' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'libraryMovieImport' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'libraryMovieStore' => ['required extra category'], // category has no rule 'required', but the column has no default, so a movie without it is not saved (backlog: library-movie-category-required)
    'libraryMusicImport' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'libraryRecipeImport' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'pluginUpdate' => ['rules() needs a request'], // rules() reads the {plugin} route parameter and the input to pick the rules
    'shortcutReorder' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'todoAddSubtask' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'todoUpdateSubtask' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'todoWorkspaceAttachCategories' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'todoWorkspaceDetachCategories' => ['no FormRequest'], // validates inline with $request->validate(), no FormRequest to compare
    'userSettingsUpdateTemperatureUnit' => ['required extra temperature_unit'], // the rule lacks required; the annotation requires the one field the endpoint exists to set
    'userUpdate' => ['rules() needs a request'], // rules() reads the {user} route parameter
];

/**
 * The FormRequest type-hinted on the controller action behind an operation, if any.
 *
 * @return class-string<FormRequest>|null
 */
function openApiFormRequest(string $method, string $path): ?string
{
    $uri = 'api/v1/' . ltrim($path, '/');

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->uri !== $uri || ! in_array($method, $route->methods(), true)) {
            continue;
        }

        $action = $route->getAction('uses');
        if (! is_string($action) || ! str_contains($action, '@')) {
            return null;
        }

        [$class, $function] = explode('@', $action);
        foreach ((new ReflectionMethod($class, $function))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                return $type->getName();
            }
        }

        return null;
    }

    return null;
}

/**
 * Top-level rule keys, and those that must be sent: `required` or `present`, but not `sometimes|required`, which
 * only applies when the key is sent.
 *
 * @param  array<string, mixed>  $rules
 * @return array{keys: list<string>, required: list<string>}
 */
function formRequestTopLevelKeys(array $rules): array
{
    $keys = [];
    $required = [];

    foreach ($rules as $key => $rule) {
        $top = explode('.', (string) $key)[0];
        $keys[$top] = true;

        $parts = array_filter(is_string($rule) ? explode('|', $rule) : (array) $rule, 'is_string');
        $isRequired = $top === $key && array_intersect(['required', 'present'], $parts) !== [] && ! in_array('sometimes', $parts, true);
        if ($isRequired) {
            $required[$top] = true;
        }

        // `confirmed` expects a second field, `<key>_confirmation`.
        if ($top === $key && in_array('confirmed', $parts, true)) {
            $keys[$top . '_confirmation'] = true;
            if ($isRequired) {
                $required[$top . '_confirmation'] = true;
            }
        }
    }

    $keys = array_keys($keys);
    $required = array_keys($required);
    sort($keys);
    sort($required);

    return ['keys' => $keys, 'required' => $required];
}

/** @return list<string> */
function openApiKeyDiff(string $label, array $annotated, array $rules): array
{
    $diff = [];
    if ($missing = array_values(array_diff($rules, $annotated))) {
        $diff[] = $label . ' missing ' . implode(',', $missing);
    }
    if ($extra = array_values(array_diff($annotated, $rules))) {
        $diff[] = $label . ' extra ' . implode(',', $extra);
    }

    return $diff;
}

/** @return array<string, list<string>> */
function openApiRequestDrift(): array
{
    $drift = [];

    foreach (openApiOperations() as $op) {
        $operation = $op['operation'];
        $class = openApiFormRequest($op['method'], $op['path']);
        $jsonBody = $operation['requestBody']['content']['application/json']['schema'] ?? null;
        $found = [];

        if ($class === null) {
            if ($jsonBody !== null) {
                $found[] = 'no FormRequest';
            }
        } else {
            try {
                // Every one of these routes runs authenticated; rules() may scope `exists:` to the user.
                $request = new $class();
                $request->setUserResolver(fn () => (new User())->forceFill(['id' => (string) Str::uuid()]));
                $rules = formRequestTopLevelKeys($request->rules());
            } catch (Throwable) {
                $rules = null;
                $found[] = 'rules() needs a request';
            }

            if ($rules !== null && $op['method'] === 'GET') {
                $query = [];
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    $parameter = openApiResolve($parameter);
                    if ($parameter['in'] === 'query') {
                        $query[] = preg_replace('/\[]$/', '', $parameter['name']);
                    }
                }
                $found = openApiKeyDiff('query', $query, $rules['keys']);
            } elseif ($rules !== null && $jsonBody !== null) {
                $schema = openApiResolve($jsonBody);
                $properties = array_keys(openApiOwnProperties($schema));
                $required = $schema['required'] ?? [];
                sort($required);

                $found = [
                    ...openApiKeyDiff('body', $properties, $rules['keys']),
                    ...openApiKeyDiff('required', $required, $rules['required']),
                ];
            } elseif ($rules !== null && $rules['keys'] !== [] && ! isset($operation['requestBody'])) {
                $found[] = 'no request body';
            }
        }

        if ($found !== []) {
            $drift[$operation['operationId']] = $found;
        }
    }

    ksort($drift);

    return $drift;
}

it('documents the request body and query of every operation as its FormRequest validates them', function () {
    $drift = openApiRequestDrift();
    $known = OPENAPI_REQUEST_DRIFT;
    ksort($known);

    $changed = [];
    foreach (array_unique([...array_keys($drift), ...array_keys($known)]) as $id) {
        if (($drift[$id] ?? []) !== ($known[$id] ?? [])) {
            $changed[] = $id . ': ' . implode('; ', $drift[$id] ?? ['(none)']) . ' (listed: ' . implode('; ', $known[$id] ?? ['(none)']) . ')';
        }
    }

    expect($changed)->toBe([], "Request drift changed:\n" . implode("\n", $changed));
});
