# solyto api — coding standards (DRAFT, in progress)

Status: working draft, first session 2026-10-13. Every rule below was
extracted from a real file in this repository — either code the owner is
unhappy with, or the owner's own reference module (`app/Api/Todos/`) showing
the intended shape. Nothing is imported from a generic Laravel style guide.
Rules are written to be checkable: a reviewer (human or agent) must be able
to say "this line violates rule X.Y", and most rules carry a grep.
How this document is built: `docs/STANDARDS_WORKFLOW.md`.

Structure:

- **Rules** — numbered, grouped by topic. Each has: the rule, why, a
  bad/good example from this repo with file and line, and a check.
- **Decisions** — choices the owner made that are not obvious from the code.
- **Open questions** — things waiting for the owner's answer, each with the
  data point that raised it, including places where the owner's own code
  breaks a proposed rule.

Concrete cleanups live in `docs/backlog/` (one entry per idea, the manigot
backlog); this file describes the target and is never a todo list. How tests are written: `docs/TESTING.md`. Working notes with the
full counts: `docs/jobs/dawn_standards/findings-*.md`.

Counts are from 2026-10-13 on `app/` and are reproducible with the greps in
each rule's "Check" line. Line numbers refer to that date.

## The recurring themes

This codebase is in better shape than the frontend was: 27 line comments
in all of `app/Api` non-test code, zero `dd()`, zero `env()` in `app/`,
`$fillable` on all 52 models, an ownership `abort_unless` on every
`show/update/destroy`, one response envelope. Where it goes wrong, it goes
wrong in the same few ways — and most of them are the owner's older code,
not the AI's:

1. **Two generations of OpenAPI annotations.** `/api/…` + inline envelope
   (186 operations, June 2026) next to `/v1/…` + `allOf SuccessResponse`
   (82, later). Neither matched `@OA\Server(url="/api/v1")`; 80 of 268
   operations pointed at paths that did not exist. Prefixes and paths are
   fixed; none remain (section 2).
2. **`exists:table,id` taken as an ownership check.** 40 rules on
   2026-10-13 (scoped in `d48f7b9`); a user could link another user's
   category, tag, genre or folder to their own record and read its name
   back (rule 3.2).
3. **`try { … } catch (\Exception $e) { report($e); return 500 }` around a
   service call** — 16 sites — when `bootstrap/app.php` already does exactly
   that for every uncaught exception (section 7).
4. **Repetition inside a service that one private method would end**:
   the same two `cache->forget` lines seven times, four byte-identical
   genre sub-CRUDs, two identical `recommend` branches (sections 4, 8).
5. **Dispatch by string and service-locator calls**: `call_user_func([$x,
   $enum->value])`, `app()->makeWith(…, ['user' => $user])`, `$this->{$route}()`
   where a `match` or a method argument would do (section 4).
6. **Formatting by habit, not by tool.** There is no formatter (rule 11.1);
   `!$x`/`! $x`, `fn()`/`fn ()`, aligned `=>` all coexist (section 11).

---

## 1. Controllers and routing

### 1.1 A controller action is: ownership check, delegate, wrap

An action receives a `FormRequest` (or a plain `Request` for reads and
one-field actions), checks ownership with `abort_unless($this->isResourceOwner(...), 403)`
where a model is bound, calls one service method, and returns
`ApiResponse::success(new XResource(...), 'message.'[, 201])`. No query, no
branch on data, no loop.

A read may combine a model with state a service computes for the response
(goals with their progress, alerts with their state): the computed state is
not part of the model, so it is passed to the resource, not stored on the
model (`GoalController::index`).

Good (`app/Api/Todos/Controllers/TodoController.php:217-224`):

```php
public function update(UpdateTodoRequest $request, Todo $todo): JsonResponse
{
    abort_unless($this->isResourceOwner($request, $todo), 403);

    $todo = $this->todoService->update($todo, $request->validated());

    return ApiResponse::success(new TodoResource($todo), 'Todo updated successfully.');
}
```

Bad (`app/Api/Calendars/Controllers/CalendarController.php:95-110`): a
`getByName` pre-check that belongs in the service, then the service call
wrapped in `try/catch` (rule 7.2). The whole file is 1 064 lines for 20
actions; the logic in it is maybe 150.

Check: `grep -rn 'foreach\|while (' app/Api/*/Controllers` — 0 is the target
(currently 0 outside annotation blocks); `grep -rn 'catch (' app/Api/*/Controllers`
→ see 7.2.

### 1.2 A foreign id from the payload is resolved through the user's scope

When an action receives an id of *another* record (a project to attach, a
todo to link), it is loaded through `Model::forUser($request->user()->id)->find($id)`
or `find` + `isResourceOwner`, never trusted because validation said it
exists.

Good (`app/Api/Calendars/Controllers/EventAttachmentController.php:136-141`):

```php
$request->validate(['todo_id' => 'required|uuid']);

$todo = Todo::forUser($request->user()->id)->find($request->todo_id);
if (!$todo) {
    return ApiResponse::notFound('Todo not found.');
}
```

Also good (`app/Api/TimeTracking/Controllers/TimeTrackingEntryController.php:161-164`).

Bad: every `category_id`, `tags.*`, `genres.*`, `parent_id`,
`categories.*`, `category_ids.*` rule listed under rule 3.2 — the id goes
from `$request->validated()` straight into `Model::create()` / `attach()`.

### 1.3 Two identical branches are one branch

If both arms of an `if` end in the same `if (! $x) return 404; return
success(new Resource($x))`, the difference is a value, not a flow.

Bad (`app/Api/Libraries/Controllers/LibraryBookController.php:131-156`, same in
`LibraryMusicController.php:131-156`):

```php
if ($type === LibraryRecommendationEnum::NEW) {
    $recommendation = $this->libraryBookService->recommendNew($request->user());

    if (! $recommendation) {
        return ApiResponse::error('No recommendation found.', 404);
    }

    return ApiResponse::success(new LibraryRecommendationResource($recommendation), '…');
}

$recommendation = $this->libraryBookService->recommend($request->user(), $type);

if (! $recommendation) {
    return ApiResponse::error('No recommendation found.', 404);
}

return ApiResponse::success(new LibraryRecommendationResource($recommendation), '…');
```

Good: the service decides (`recommend(User $user, LibraryRecommendationEnum
$type)` handles `NEW` internally, see 4.3); the controller has one call and
one `if`.

### 1.4 Routes: one file, two `v1` groups, domain prefixes, resource line last

`routes/api.php` only. Public group (`health`, `auth/*`, throttled by named
limiters) and the `auth:sanctum` group. Inside: `Route::prefix('<domain>')->group()`,
custom actions first, `Route::apiResource('/', XController::class)->parameters(['' => 'x'])`
last so `due-date` is not swallowed by `{todo}` (`routes/api.php:152-167`).
Sub-resources are explicit lines next to the resource (`:162-164`). Flat
lines inside a domain block (`:353-354` `recipes/import/{service}` then
`apiResource('recipes')`) are the exception; they should be a `recipes`
sub-block like the siblings.

A group that contains `apiResource('/', …)` needs `->name('x.')`: it is
what keeps the generated names unique (`todos.index`, `notes.index`, …;
without it all thirteen would be `index`, `store`, …). No other route or group
gets a name without a caller (`grep -rn "route('" app` finds only the
Telegram webhook name from `routes/web.php`). Today: thirteen named groups,
each with one `apiResource('/', …)` (owner decision, 2026-10-14), plus the
`widgets.` group, whose caller is the widget-token gate in
`AppServiceProvider::boot()`: every route in it is named, because an
unnamed one would answer 401 to a widget token. Route caching is not used, so duplicate names are harmless at
runtime.

Check: `grep -c 'Route::' routes/*.php` — only `api.php` and `web.php`
exist; a new route file is a violation. One exception (owner decision,
2026-11-23): `routes/ai.php` holds the MCP endpoint, because the
`laravel/mcp` package loads that file by convention; it registers nothing
unless `MCP_ENABLED` is set.

### 1.5 The health route follows the same rules as everything else

`routes/api.php` health is a closure that reads `config('app.version')` and
returns through `ApiResponse::success` (since `f3545db`; before that it was
`response()->json([...])` with `env('API_VERSION', '1.0.7')`). Laravel 12
(configuration.md, "Configuration Caching", confirmed 2026-10-13): after
`config:cache` the `.env` file is not loaded and `env()` returns only real OS
environment variables, so the version silently falls back to `'1.0.7'` in
production. `env()` belongs in `config/*.php`.

Check: `grep -rn "env(" routes app` → 0 (`bootstrap/app.php:25`
`env('TRUSTED_PROXIES')` is the one legitimate call: bootstrap runs before
config exists).

Exception (rule 13.5): the health body is a pinned legacy contract. Every
frontend's self-hosted setup reads `app` and `version` at the top level, so
health merges them into the top level of the `ApiResponse::success` envelope
in addition to `data` (pinned by `tests/Unit/ClientContractTest.php`).

## 2. OpenAPI annotations

The spec is generated from `@OA` docblocks on every action (347 operations)
and `@OA\Schema` on 64 of 68 resources. It is built by L5-Swagger
(`php artisan l5-swagger:generate`); L5-Swagger's own default analyser reads
attributes only, so `App\OpenApi\DocBlockConfigFactory` (bound in
`AppServiceProvider`) gives it the docblock analyser — not
`config/l5-swagger.php`, where an object breaks `config:cache`.
`tests/Unit/OpenApiSpecTest.php` builds the spec through that same path and
fails on any swagger-php warning or failed validation, on a missing or
duplicate `operationId` (rule 2.5), on a documented operation without a
route (`OPENAPI_KNOWN_DRIFT`, rule 2.2) and on an `/api/v1` route without an
operation (`OPENAPI_UNDOCUMENTED_ROUTES`, rule 2.2). At runtime the spec is
read through `App\Shared\Services\OpenApiSpecService`, which builds
`storage/api-docs/api-docs.json` on first use when it is missing.

The annotations are also the MCP server's tool definitions: the MCP
generator (`App\Mcp\Services\McpToolGenerator`) turns each
exposed operation into a tool named after its `operationId` in snake_case,
describes it with `summary` and `description`, and builds its input from the
parameters and request body and its output from the response's `data`. A
change to an annotation changes the tool; there is no MCP code to update. A model that has never seen solyto picks and
calls operations from that text alone, so rules 2.7–2.10 write it for a
model. `tests/Unit/OpenApiLlmAuditTest.php` and
`tests/Unit/OpenApiRequestBodyDriftTest.php` check them.

### 2.1 Operation paths are relative to `@OA\Server`

`app/OpenApi/OpenApiSpec.php:12` declares `@OA\Server(url="/api/v1")`, so
operation paths carry no prefix: `path="/todos"`, never `/api/todos` or
`/v1/todos` (those generate `/api/v1/api/…` and `/api/v1/v1/…`). All
operations follow this since OQ-1 was decided (2026-10-13), and
`OpenApiSpecTest` prepends the server URL instead of normalising prefixes.

Good: `app/Api/Todos/Controllers/TodoController.php:25` `path="/todos"`.

Check: `grep -rcE 'path="/(api|v1)/' app/Api/*/Controllers` → all 0.

### 2.2 The path in the annotation is the path in `routes/api.php`

The route table is the source of truth; when they disagree, the annotation
is fixed, not the route. The 80 drifting operations of 2026-10-13
(`/check-ins` for prefix `check-in`, `/time-tracking-entries` for
`time-tracking/entries`, `/user-settings/*` for `users/me/settings/*`, …)
were fixed module by module (job `fix`, 2026-10-13).

The last drifting operation, `LibraryMusicController::searchAlbumOnDeezer()`
(`GET /libraries/music/search/deezer/{artist}/{album}`, no route), was
removed with its annotation and known-drift entry in `2afca11`
(2026-10-29); Deezer search is `GET /libraries/music/search/deezer/{query}`.
The constant stays, empty, so a new drift fails the test. (The empty
`TelegramBotConnectionController::confirmToken()` stub and the empty
`GET notes/export` stub were deleted with their annotations and route,
owner decision, 2026-10-14.) `OpenApiSpecTest` compares
the drift exactly, so a new drift and a silently fixed one both fail.

The other direction holds too: every `/api/v1` route has an operation with
the same method and path. `HEAD` (added to every `GET`) and `PATCH` on a
route that also answers `PUT` (`apiResource` updates) are not documented
separately. A route that stays out of the spec on purpose is listed in
`OPENAPI_UNDOCUMENTED_ROUTES` with the reason; today that is only the CORS
preflight `OPTIONS libraries/covers/{type}/{fileName}`. The 19 routes found
missing when the check was added (passkeys, `health`, export, password
reset/change, `PUT users/{user}`, calendar and shortcut order, calendar
delete, plant cover) were documented in job `vig` (2026-12-21); two of them
(`DELETE libraries/plants/{plant}`, `DELETE shortcuts/{shortcut}`) had an
annotation on the wrong method that a newer docblock above it had orphaned.
An `@OA` block belongs directly above the action it documents.

Check: `OPENAPI_KNOWN_DRIFT` length = 0; `OPENAPI_UNDOCUMENTED_ROUTES` holds
only routes that are not API actions.

### 2.3 Responses reference the envelope, never redefine it

Success bodies are `allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")}`
plus one `data` property; errors are `@OA\JsonContent(ref="#/components/schemas/ErrorResponse")` (validation 422s: `ValidationErrorResponse`, rule 2.4).

Good (`TodoController.php:35-39`):

```php
 *         @OA\JsonContent(
 *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
 *
 *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Todo"))
 *         )
```

Bad (`LibraryBookController.php:37-42`, 137 times in 20 files):

```php
 *         @OA\JsonContent(
 *
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Books retrieved successfully."),
 *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/LibraryBook"))
 *         )
```

Check: `grep -rnE '@OA\\Property\(property="(success|message)"' app/Api/*/Controllers` → 0.

### 2.4 422 validation errors use `ValidationErrorResponse`

A FormRequest or `validate()` failure always returns per-field `errors`
(`bootstrap/app.php` → `ApiResponse::validationError()`), so its 422 response
references `ValidationErrorResponse`. `ErrorResponse` is for 422s the code
raises itself without field errors (`FeedController::testFeed`,
`storeSubscription`: "Feed URL doesn't seem valid"). Owner decision OQ-2.

Check: `grep -rn 'response=422, description="Validation error"' app/Api/*/Controllers | grep -c 'schemas/ErrorResponse'` → 0.

### 2.5 `operationId` is module first, `<module><Resource><Action>`, unique and stable

The `operationId` is the MCP tool name (`calendarEventStore` →
`calendar_event_store`), so it starts with its module and tools group by
module: `todoStore`, `calendarEventOccurrenceUpdate`, `libraryBookSearch`,
`timeTrackingEntryDestroy`, `budgetValueIndex`. The allowed first words per
tag are `OPENAPI_TAG_ID_PREFIXES` in `OpenApiLlmAuditTest`; Finances uses
`budget` and `wealth`. Actions are the controller verbs (`Index`, `Show`,
`Store`, `Update`, `Destroy`) or a plain verb for anything else
(`Recommend`, `Search`, `Import`, `Reorder`). Every operation has one and
none repeats: duplicates are invalid OpenAPI and break generated clients.

Once released, an id does not change: renaming it renames an MCP tool and
breaks its users. All ids were normalised once in job `chrissy`
(2026-12-21, `listLibraryBooks` → `libraryBookIndex`, `storeWealthField` →
`wealthFieldStore`, `passkeyIndex` → `authPasskeyIndex`, …).

Check: `OpenApiSpecTest` (“gives every operation a unique operationId”)
fails on a missing or duplicate id; `OpenApiLlmAuditTest` fails on an id
that does not start with its tag's prefix.

### 2.6 Rules, request-body annotation and resource schema change in the same commit

The FormRequest is the contract; the `@OA\RequestBody` and the resource's
`@OA\Schema` are its documentation. Drift today, all in the owner's
reference module, was fixed in `ca1627b` (`{todo}` is documented as a UUID,
`TodoResource` and its schema agree). Resource schemas no longer drift: the
only allow-listed entry in `ResourceSchemaDriftTest` is `StatisticsResource`
(a schema-only class).

Check: `php artisan test tests/Unit/ResourceSchemaDriftTest.php` compares
each resource's top-level `@OA\Schema` properties with its `toArray()` keys
(known drift is allow-listed in the test).
`tests/Unit/OpenApiRequestBodyDriftTest.php` compares each JSON
`@OA\RequestBody` (for a `GET`, the query parameters) with the `rules()` of
the FormRequest on the route's action: the same top-level keys and the same
`required` list (`required` or `present`, not `sometimes|required`; a
`confirmed` key adds `<key>_confirmation`). A mismatch that is right on
purpose, an action that validates inline, or a `rules()` that needs the
route is listed in `OPENAPI_REQUEST_DRIFT` with the reason. Nested keys,
types and enums are not compared; the reviewer diffs those for the touched
endpoint.

### 2.7 Every operation has a `summary` and a `description` written for a model

`summary` is a short imperative phrase (“Create a todo”). `description` is
one or two sentences: what the operation does, when to use it rather than
the operation next to it, and what it does not do where that is a likely
mistake (“Replaces all of the todo's tags”, “Deletes the category together
with every note in it”, “It adds nothing to the library”). Name the other
operation by its `operationId`. Concrete, no marketing, no UI wording.

Good (`TodoController::listDueDate`): “Returns every todo, open or
completed, due 30 days ago or later (no upper limit), for a calendar view.
Category, tags and subtasks are not included, and todos without a due date
are left out; use todoIndex for those.”

If an operation cannot be described honestly because its behaviour is
confusing, describe what it does and file a backlog entry; the annotation
never describes behaviour the code does not have.

Check: `OpenApiLlmAuditTest` (empty `OPENAPI_LLM_GAPS`); an `operationId`
named in a description must exist.

### 2.8 Every parameter and body field is described, with its provenance

Every path and query parameter and every top-level body property has a
`description`. Ids say where they come from (“A todo id from todoIndex.”,
“The event's uri (not its id) from calendarEventIndex.”). Enums, formats
(`date`, `uuid`), ranges (`minimum`/`maximum`, `maxLength`) and defaults
are annotated where the FormRequest or the model has them. Dates say their
format and timezone. Query filters, paging (`offset`/`limit`, `page`) and
sorting are annotated wherever the action reads them, also when the
controller reads them without a FormRequest. A success response that returns
data declares a `data` schema; one whose `data` is null references the bare
`SuccessResponse`. Binary responses declare their media type
(`@OA\MediaType(mediaType="application/octet-stream")`).

Check: `OpenApiLlmAuditTest`.

### 2.9 One declared tag per module

Every operation has exactly one tag, its module's, declared with a one-line
`description` in `app/OpenApi/OpenApiSpec.php`. Tags become MCP toolsets.
Libraries keep one tag per library type (`Libraries - Books`, …; owner
decision, 2026-12-21) because one Libraries toolset would hold about 90
tools. In-app notifications, notification settings and push subscriptions
share `Notifications`.

Check: `OpenApiLlmAuditTest` (“declares every operation tag …”).

### 2.10 What the MCP server does not expose

Whole areas are excluded by tag (or `METHOD /path`) in the MCP generator's
central list in `config/mcp.php`: `Auth`, `Users`, `User Settings`,
`Widgets`, `Telegram`, `Export`, `Health`, `Plugins`, `Integrations`
(owner decision OQ-C, 2026-12-21). A single operation inside an exposed
module is excluded with `x={"mcp": false}` in its own annotation: flows that
take third-party credentials or URLs (external calendar accounts, calendar,
contact and feed imports), push subscriptions and friend requests. Uploads
(`multipart/form-data`) and binary responses are skipped by the generator
and need no marking. A new operation that a model should not call gets
`x={"mcp": false}` in the same commit; `x-mcp` is never `true`.

Check: `OpenApiLlmAuditTest` reads `mcp.excluded_tags`/`mcp.excluded_paths`
and fails on an entry that matches no operation or an `x-mcp` value other
than `false`; it uses the generator's own exclusion check, so the audit and
the tools cannot disagree. `McpToolsSnapshotTest` pins the exposed tool
names (`tests/Fixtures/mcp-tools.txt`), so every change in exposure shows in
the diff.

## 3. Requests and validation

### 3.1 Every endpoint that validates input has a FormRequest; no inline validation

`app/Api/<Module>/Requests/<Verb><Resource>Request.php`, pipe-string rules,
`sometimes` on update rules, `attributes()` where a field name would read
badly (`StoreTodoRequest.php:29-34`). No inline `$request->validate([...])`,
whatever the size of the shape (owner decision, 2026-10-14). 20 inline sites
remain and are to be converted, e.g. `TodoController.php:320` (one field).
Good: `UpdateNotificationSettingsRequest` (36 fields, moved out of the controller).

Arrays instead of pipe strings only when a rule object is in the list
(`RegisterRequest.php:15` `['required', 'confirmed', Password::defaults()]`).

Check: `grep -rn '\$request->validate(' app/Api/*/Controllers` → 0 (20 today).

### 3.2 `exists:` proves existence, not ownership

`exists:todo_categories,id` accepts any user's category. Because
`todo_categories`, `tags`, `note_categories` and the genre tables use
auto-increment ids, another user's id is a small integer away. The rule:
a foreign id that must belong to the caller is validated with a scoped
rule **or** resolved through `forUser` in the service — one of the two,
on every such field.

Bad (`app/Api/Todos/Requests/StoreTodoRequest.php:20-22`, flows unchecked
through `TodoService::create:159-168` into `Todo::create($data)` and
`tags()->attach`; the response then serialises the foreign category via
`TodoResource.php:45`):

```php
'category_id' => 'nullable|exists:todo_categories,id',
'tags' => 'nullable|array',
'tags.*' => 'exists:tags,id',
```

Good — scoped rule (Laravel 12 validation docs, `Rule::exists(...)->where(...)`,
confirmed 2026-10-13):

```php
'category_id' => ['nullable', Rule::exists('todo_categories', 'id')->where('user_id', $this->user()->id)],
```

or scoped lookup in the service, as `EventAttachmentController.php:138` and
`TimeTrackingEntryController.php:161-164` already do.

Still bare: `ShareCalendarRequest.php:14` (`friend_id`),
`StoreFriendRequestRequest.php:12` (`receiver_id`), the time-tracking
`project_id` / `category_id` rules (`StoreTimeTrackingEntryRequest.php:17`,
`UpdateTimeTrackingEntryRequest.php:17`, `TimeTrackingEntryController.php:261,387`).
Attribution never comes from the payload: `DevRequestService::create(User $user, …)`
sets `created_by_user_id` from `$request->user()` (OQ-8).

Check: `grep -rn "exists:" app/Api --include=*.php | grep -v Tests` — every
hit either uses `Rule::exists(...)->where('user_id', …)` or names a service
line that re-scopes it. Currently 6 bare hits (above); 33 rules use `Rule::exists`.

### 3.3 `authorize()` stays empty; ownership is a controller line

0 of 106 requests implement `authorize()`; `HandlesApiAuth::isResourceOwner`
in the controller is the single place. Do not start a second one.

### 3.4 A request validates; it does not act

`LoginRequest::authenticate()` (`app/Api/Users/Requests/LoginRequest.php:21-38`)
runs `Auth::attempt` and the email-verification check — Laravel Breeze's
pattern, the owner's code. Accepted as is (Decisions); new requests do not
get methods beyond `rules()`, `attributes()`, `messages()`. MCP tool calls
run through the routes, so they use the FormRequests as they are.

Two older requests also have behaviour, not yet decided:
`ChangePasswordRequest::withValidator()` (checks the current password,
`ChangePasswordRequest.php:27`) and `UpdateUserRequest::prepareForValidation()`
(drops `role` for non-admins and empty password fields, `UpdateUserRequest.php:34`).

## 4. Services

Reference: `app/Api/Todos/Services/TodoService.php`. 81 services share one
shape: constructor-promoted `private readonly` collaborators, typed class
constants for cache keys, `list/find/create/update/destroy`, reads through
`UserCacheService::remember`, writes ending in `forget`. The rules below
are about the places that drift from it.

### 4.1 A service takes the user as a method argument, never in its constructor

Services are container singletons; a `User` in the constructor makes the
class un-injectable and forces every caller through `app()->makeWith`.

Bad (fixed in `ca1627b`): `LibraryReleases` took the user in its
constructor, so its 7 call sites built it with
`app()->makeWith(LibraryReleases::class, ['user' => $user])`. It now takes
`User $user` per method (`LibraryReleases::getMusicReleases(User $user)`).

Good: `TodoService::list(User $user)`,
`CalendarService::listEvents(User $user, string $yearMonth)`.

Known violation: `ExportService` takes `private readonly User $user` in its
constructor (`app/Api/Export/Services/ExportService.php:31`) and is built
with `new ExportService($user, $job)` (`ProcessExport.php:38`,
`ExportUserData.php:39`).

Check: `grep -rn 'makeWith' app` → 0; `grep -rn 'User \$user' app/Api/*/Services --include=*.php | grep __construct` → 0.
That grep only sees one-line constructors; it misses `ExportService`, whose
constructor spans several lines.

### 4.2 Collaborators are injected, not located

`app(XService::class)` inside a service method is acceptable only in
`QuickAddService`, which resolves the target module's service late per
content type (`app/Shared/Services/QuickAddService.php:97-239`), and in
`ExportService::export:45-61` (15 feature services behind a `match`;
injecting all 15 would be worse). Inside a module service, inject.

Check: `grep -rn 'app(' app/Api/*/Services` → `ExportService.php:46-60` only.

### 4.3 Dispatch on an enum is a `match`, not a string call

`call_user_func([$recommender, $type->value])`
(`app/Api/Libraries/Services/LibraryBookService.php:118`,
`LibraryMusicService.php:120`) and `$this->{$this->routes[$name]}()`
(`app/Bots/Traits/IsTelegramBot.php:162`) hide the four possible targets from
the reader, the IDE and a static analyser. `LibraryRecommendationEnum` has
four cases, `LibraryRecommender` four public methods.

Good shape (owner's `app/Shared/Services/QuickAddService.php:81-130`):

```php
return match ($contentType) {
    QuickAddContentType::Todo   => $this->commitTodo($user, $content, $metadata),
    QuickAddContentType::Music  => $this->commitMusic($user, $content),
    // …
};
```

Check: `grep -rn 'call_user_func\|\$this->{\$' app` → 0.

### 4.4 Repeated housekeeping lines become one private method

The pair `forget([CACHE_KEY, $id]); forget([CACHE_KEY_DUE, $id]);` appeared
seven times in `TodoService.php`; it is now `forgetUser()` (`TodoService`,
`TimeTrackingService`, `NoteService`). Rule: when the same two or more
statements appear in a third method of one class, they are a `private function forgetUser(string $userId): void`.
This applies to the reference module too (OQ-3, 2026-10-13).

Check: `grep -c 'cache->forget' app/Api/*/Services/*.php` — a service with
more `forget` lines than public methods has copies.

### 4.5 A method that returns its argument does not exist

`findGenre(LibraryBookGenre $genre): LibraryBookGenre { return $genre; }`
(`LibraryBookService.php:170-173`, same in `LibraryMovieService.php:166`,
`LibraryGameService.php:126`, `LibraryMusicService.php:174`). `TodoService::find:51-56`
loads relations and so earns its place; a pass-through is deleted and the
controller returns the bound model.

Check: `grep -rn -A3 'function find' app/Api/*/Services | grep -B2 'return \$[a-z]*;$'`.

### 4.6 Return types say what comes back

`: mixed` on 20 methods (11 files), `: ?array` on 42 (19 files), almost all
in `Libraries`. `recommendNew(User $user): mixed` (`LibraryBookService.php:121`)
returns a recommendation array or `null`; `import(...): mixed`
(`LibraryGameService.php:113`) returns a model or `null`. For external JSON
the repo already has DTOs (`app/Api/Libraries/DTOs/*ReleaseDTO.php`,
`*SearchResultDTO.php`): `search()` returns `array<XSearchResultDTO>`,
`import()` returns `?XDTO`. `mixed` is only honest on a generic callback
wrapper (`UserCacheService::remember:56`, `BaseNotification::withLocale:24`).

Check: `grep -rn '): mixed' app/Api/*/Services` → the two wrapper cases only.

### 4.7 One aggregate, one service; sub-resources inside it

`TodoService` covers todos + subtasks + recurrence; `TodoCategoryService`
and `TodoWorkspaceService` are separate aggregates. The four
`Library{Book,Movie,Game,Music}Service` each carry a genre sub-CRUD that is
byte-identical after renaming (`diff` of the genre blocks: 2 lines) plus
four `Library*GenreController` files of 220 lines each. They stay as four
copies (OQ-4, decided 2026-10-13: leave as is): no `LibraryGenreService`
parameterised by model class, because "no new abstractions" wins here. A
genre change is made in all four; no fifth copy is added.

### 4.8 Catch what you can handle, by type

Services catch the exception their call can raise (`ConnectionException`
in `DeezerService.php:52`, `UniqueConstraintViolationException` in
`FeedService.php:320`, `InvalidFormatException` in `SteamService.php:47`)
and return a domain value. `catch (\Exception)` is acceptable only when
probing (`TodoService::resolveDate:137-153` tries four date formats). It is
not acceptable to swallow a handler's error and return `false`
(`IsTelegramBot.php:161-167`), or to turn "service down" and "no results"
into the same `null` (`TmdbService.php:234,265,287`, `GoodreadsService.php:47,113`).

Check: `grep -rn 'catch (\\Exception\|catch (\\Throwable' app/Api/*/Services app/Shared/Services`
— each hit is a probe or has a why-comment.

### 4.9 `Log::info` is not a trace

Logging in services is for failures the code cannot raise
(`UserCacheService.php:39,50,84,104` warn with the key, never the payload).
`NoteImportService.php:59,63,81,89,95` logs every path it walks at `info`
level. Delete those; the queue and `pail` already show the job.

Check: `grep -rn 'Log::info' app` → 11 today, target 0 outside commands.

## 5. Models and queries

### 5.1 A model is `$fillable`, casts, typed relations, scopes, factory wiring — nothing else

Reference `app/Api/Todos/Models/Todo.php`. All 52 models use `$fillable`
(`$guarded`: 0). Relations declare their return type everywhere except
`app/Api/Users/Models/User.php:101-126` (`friends()`,
`sentFriendRequests()`, `receivedFriendRequests()`, `allFriendRequests()` —
the first returns a query builder, which the missing type conceals).
Business logic beyond role checks (`User::isAdmin`) and relations belongs in
the service: `NoteCategory::getAncestors()` (`:97`) is a tree walk that
should live in `NoteCategoryService`.

A scope that names a filter on the model's own columns and relations is
fine and gives the model a vocabulary (`scopeForUser`,
`Alert::scopeSwitchedOff`). Anything that computes, walks, writes, or
depends on the time or the user's settings belongs in the service.

Check: `grep -rnE 'public function [a-zA-Z]+\(\)$' app/Api/*/Models` → 0.

### 5.2 `scopeForUser` is the tenant scope and every list query starts with it

37 of 37 user-owned models have it; every `list()` in every service starts
with `Model::forUser($user->id)`. Keep it that way. The signature is
`scopeForUser(Builder $query, string $userId)` (Eloquent `Builder`; user ids
are UUID strings) in all 37 models (OQ-5, decided 2026-10-13).

Check: `grep -rn '::where(' app/Api/*/Services | grep -v forUser` — each
hit must be a non-user-owned table.

### 5.3 Casts in `$casts`

45 models use `protected $casts`, 2 use the `casts()` method
(`User.php`, `Passkey.php`). Both are documented in Laravel 12; this repo
uses the property. Do not mix within a module.

Check: `grep -rl 'function casts()' app/Api/*/Models` → the two existing.

### 5.4 UUID or auto-increment follows the migration, and the annotation follows the model

22 models carry `HasUuids` (`todos`, `notes`, `users`, projects, …), 30 are
integer-keyed (categories, genres, tags, subtasks, settings). That split is
by design and is why rule 3.2 matters for the integer ones. The `@OA`
parameter type must match: `TodoController.php:93` says `type="integer"`
for a UUID.

### 5.5 No raw SQL, and never `pgsql` from the app

Application code uses Eloquent and the query builder only: no `whereRaw`,
`selectRaw`, `orderByRaw`, `DB::raw`, `DB::select` or `DB::statement`
(owner decision, 2026-11-23). Where the query builder can't express
something, the query fetches plain columns and PHP does the rest: a user's
tags are compared case-insensitively in PHP (`TodoService::sameName`), and
client versions are counted with `countBy()` (`ClientVersions`). A search
`like` is a plain `where(..., 'like', …)`; `%` and `_` in the term act as
wildcards.

The one exception is `app/Dav`: the SabreDAV backends (`AppCalendarsPDO`,
`AppContactsPDO`, `Principals`) work through PDO statements because that is
how Sabre's storage layer is built. Migrations are not application code and
may use raw SQL where the schema builder can't express a change.

`DB::connection('pgsql')` outside `app/Dav`: `StatisticsService.php:35`
(read) and the two Contacts repair commands (write). Nothing new touches
`pgsql` from `app/Api` without being flagged first (project hard rule).

Check: `grep -rnE 'Raw\(|DB::(raw|select|statement)\(' app --include=*.php | grep -v -e /Tests/ -e '^app/Dav/'` → 0;
`grep -rn "connection('pgsql')" app/Api app/Shared | grep -v Tests` → the three existing files.

## 6. Resources

### 6.1 Every relation is `whenLoaded`; the service decides what is loaded

`TodoResource.php:45-50`: `category`, `tags`, `subtasks` through `whenLoaded`,
`TodoService::list` eager-loads the three. Three resources read a relation
directly: `DevRequestCommentResource.php:36` (`$this->user->name`),
`FeedSubscriptionResource.php:34` (`$this->feed->url`),
`DevRequestResource.php:64` (`$this->comments->count()` — a query per item
in a list). Either `whenLoaded` + eager load, or `withCount('comments')`.

Check: `grep -rnE '\$this->(user|feed|comments)->' app/Api/*/Resources` → 0.

### 6.2 Every resource has a schema, and the schema lists what `toArray` returns

All 68 resources carry `@OA\Schema`, and none drifts from its `toArray()`
(rule 2.6). Field names are the column names, snake_case.

Check: `grep -rL '@OA\\Schema' app/Api/*/Resources` → 0.

### 6.3 Closing parens stay with the call

`TodoResource.php:45-50` puts the `)` of each `whenLoaded(…, fn () => …)` on
its own line; nothing else in the repo does. One line per field.

## 7. Errors and responses

### 7.1 Every JSON body is built by `ApiResponse`

`app/Api/ApiResponse.php` is the only `response()->json` in `app/`
(verified: 0 other hits). Status codes: 201 create, 200 everything else
including deletes (`data: null`), 422/401/403/404/405/429 from the central
map. The health route (rule 1.5) builds its body with `ApiResponse::success`
and only adds the legacy top-level `app` and `version` keys.

Exception (owner decision, 2026-11-23): the clipboard creates (`store`,
`storeImage`, `storeFile`) return 200, not 201, because apps up to 1.1.x
expect 200 from them.

### 7.2 Throw; do not catch what `bootstrap/app.php` already renders

`bootstrap/app.php:41-90` maps `ValidationException`, `AuthorizationException`,
`AuthenticationException`, `ModelNotFoundException`, `NotFoundHttpException`,
`MethodNotAllowedHttpException`, `QueryException`, `ThrottleRequestsException`,
`HttpException` and finally any `Throwable` → `ApiResponse::serverError`.
Laravel reports the exception before rendering it. So this adds nothing but
a different sentence (it was in `CalendarController` 10 times and
`ContactController` 6 times; all removed in `ca1627b`):

Bad (former `app/Api/Calendars/Controllers/CalendarController.php:103-108`):

```php
try {
    $calendar = $this->calendarService->create($request->user(), $data);
} catch (\Exception $e) {
    report($e);
    return ApiResponse::error('Error creating calendar', 500);
}
```

Good (`TodoController.php:160-165`): call the service, return success.

A **typed** domain exception mapped to a non-500 status is different and
fine where it happens (`FeedController.php:350-355` `FeedAlreadySubscribedException`
→ 409); when the same exception is caught in a second controller, it moves
into the central map instead (`ImportException` → 404, caught by both import
controllers until 2026-11-23). `AuthController.php:111,246,331,358` and `PasskeyController.php:34,59`
(`\RuntimeException`/`ValidationException` → 401, 400 or 422) are this kind
and stay. The register endpoint's `\RuntimeException` →
`serverError($e->getMessage())` catch (a 500 with the service's message, not
a status mapping) was removed in `ca1627b`.

Check: `grep -rn -A2 'catch (\\Exception' app/Api/*/Controllers | grep -c 'report('` → 0.

### 7.3 Pre-checks that return a status are service questions

`if ($this->calendarService->getByName(...) !== null) return error(409)`
(`CalendarController.php:99-101`, `ContactController.php:93-95`): the
"already exists" decision is the service's; it throws a typed exception
(or returns a result the controller maps once). A controller never queries
to decide.

### 7.4 Messages are sentences, ending in a period, English, no interpolation of user data

`'Todo created successfully.'`, `'No recommendation found.'`. Error messages
never echo input; `bootstrap/app.php:62-63` interpolates only the model
class name.

## 8. Caching

### 8.1 Per-user cache goes through `UserCacheService` with `[CACHE_KEY, $user->id]` keys

`app/Shared/Services/UserCacheService.php` (store `user_data`, keys joined
with `_`, failures logged with the key only). The `Cache::` facade is for
short-lived non-user data only: the Spotify client token
(`SpotifyService.php`) and WebAuthn challenges keyed by user/ip for 60 s
(`PasskeyService.php:25,128`); the bot's `ConversationState` has its own
store. Keys are `private const string CACHE_KEY = 'todos'` on the service
that owns them; TTL a `private const int`. A key is `public` only when
another service in the same module must drop it and can't call the owner
without a cycle: deleting a tracker deletes its values, so
`CheckInTrackerService` forgets `CheckInService::VALUES_CACHE_KEY`. Entries that a write must drop
as a group are tagged (`storeTagged`/`getTagged`/`rememberTagged`/
`forgetTagged`): every one carries `UserCacheService::userTag()`, and the
owning service builds the tag list in one public static method that reads,
writes and forgets all use (`CalendarService::eventCacheTags`,
`ContactService::contactCacheTags`), because an entry is only found with the
tags, in the order, it was stored with. `cache:prune-stale-tags user_data`
runs hourly (`routes/console.php`).

Atomic locks are not cached data and use `Cache::lock` directly (owner
decision, 2026-11-23): `OpmlImportService` locks a user's feed import so two
can't run at once.

Check: `grep -rln 'Cache::' app/Api/*/Services` → the two files above and
`OpmlImportService.php` (`Cache::lock` only).

### 8.2 Every write forgets every key its reads use

`TodoService::create/update/destroy/addSubtask/updateSubtask/destroySubtask`
all forget both `todos` and `todos_due` because subtasks appear in the todo
list payload. Per-calendar event caches are dropped by flushing the
calendar's tag, `flushTags([CalendarService::eventCacheTag($userId,
$calendarId)])`, which clears that user's listings of that calendar only;
account deletion flushes the user tag (`UserService::forgetUserCache`).
No Redis `KEYS` or `SCAN` on a write path. Rule 4.4 governs the shape of the
forget block.

### 8.3 `remember` reads once

`UserCacheService::remember:56-69` does one `get()` with a null check
(was `has()` → `get()` → `get()`, fixed in `ca1627b`). `get()` treats any
falsy cached value as a miss; that stays (owner decision, 2026-10-14:
e.g. `WeatherService` returns `[]` on an API failure, which must not be
cached).

## 9. Jobs, commands, schedule

### 9.1 A job carries ids, not models

`SyncFeed(string $feedId)`, `ProcessExport(string $userId, int $jobId)`,
`ScaleProfileImage(string $path)` re-read state in `handle()`. The four
jobs that took `public User $user` (`ImportCalendars`, `ImportContacts`,
and the cache refresh jobs removed on 2026-11-14) take `string $userId`
since `ca1627b`. No job uses `SerializesModels`, so a
model in a job payload would be serialised whole and used stale.

Check: `grep -rln 'User \$user' app/Api/*/Jobs` → 0, or every such file has `SerializesModels`.

### 9.2 `$tries`/`$timeout` are set when the default is wrong, with the reason

`SyncFeeds` (`tries = 1`, `timeout = 60`) and `SyncFeed` (`tries = 2`,
`timeout = 240`) say why in the owner's commit (one poisoned feed must not
retry forever). The `Grab*Releases` jobs each call one external API
(Deezer, Hardcover, TMDB) per user and set `tries = 1`, `timeout = 300`
(2026-10-14): a retry would re-send release notifications. Any `$timeout`
must stay below the queue's `retry_after` of 360 s
(`config/queue.php:44,54`). `ImportCalendars` / `ImportContacts` stay on
defaults for now (owner decision, 2026-10-14).

### 9.3 Schedule in `routes/console.php`, grouped by module; commands in the module, registered in `bootstrap/app.php`

`routes/console.php` is the model (grouping comments, `Schedule::job` /
`Schedule::command`, a deactivated line keeps a reason naming the job,
`:21-24`). Commands live in `app/Api/<Module>/Commands` or `app/Bots/Commands`
and the directory must be in `bootstrap/app.php:32-40` — a new module's
first command adds a line there. No `app/Console`.

### 9.4 User-facing messages are Notifications extending `BaseNotification`

`app/Shared/Notifications/BaseNotification.php` resolves channels from the
user's per-type settings and wraps copy in `withLocale`. Copy comes from
`resources/lang/*` (`__('notifications.…')`); the bot uses the
`SolytoMessage` enum of translation keys (`app/Bots/Messages/SolytoMessage.php`).
No literal user-facing string in a notification or bot reply.
Operator alerts (`AdminNotification`, ntfy) are not user-facing (Decisions).

Check: `grep -rn "sendMessage(\|replyWithText('" app/Bots | grep -v trans` → 0.

## 10. Comments and docblocks

### 10.1 The default is zero comments; a comment says why, never what

27 `//` lines in all non-test `app/Api` code. The ones that exist are the
right kind: `LibraryReleases.php:33-37` (a deferred decision, names the
job), `RepairCorruptedVCards.php:101-113` (two repair strategies),
`UserCacheService.php:19-20` (why a non-positive TTL means forever),
`BaseNotification.php:50-51` (why `refresh()` after `firstOrCreate`). Tests
follow the same rule (`CalendarApiTest.php:141-151` explains a fixture's
boundary, not the assertion).

Not wanted: narration (`// fall through to strategy 2`), restating the
code, `TODO` without an issue (0 today — keep it).

### 10.2 Docblocks only for `@OA`, `@mixin` on resources, relation generics, and a `@throws` the type system cannot say

Controllers carry the `@OA` operation; resources the `@OA\Schema`. A resource
that reads a wrapped model or DTO through `$this->` carries `@mixin <Class>`
(imported, short name) after its `@OA\Schema`, so PHPStan sees the wrapped
type (`TodoResource`, `CalendarResource` → `CalendarDTO`); resources that
read arrays (`$this['x']`, `$this->resource['x']`) have none. Every
Eloquent relation carries a one-line `/** @return HasMany<Todo, $this> */`
naming the related model, so PHPStan types what it returns. A
`@return array<string, mixed>` on `toArray()` (20 resources, Laravel's stub
line) and `@return array<int, string>` where the generic shape is the
information (`CheckInService.php:38`, `SyncFeed.php:32`) are fine; no
`@param`/`@return` that repeats a native type, no class-level summary
blocks. (`tests/TestCase.php` is the one file with prose docblocks and
earns them.)

Check: `grep -rn '@param\|@return' app/Api app/Shared | grep -v 'array<' | grep -vE '@return (HasMany|BelongsTo|HasOne|BelongsToMany)<'`
→ 3 today (`TmdbService.php:154`, `TimeTrackingService.php:106`,
`UserService.php:163`).
`grep -rEB1 'public function \w+\(\): (HasMany|BelongsTo|HasOne|BelongsToMany)$' app | grep -vE '@return|public function|^--$'`
→ 0 (every relation has its `@return`).
`grep -rLE '@mixin' $(grep -rl 'extends JsonResource' app)` → 6 today: resources
that read arrays, their own properties or `$this->resource` directly.

## 11. Formatting

### 11.1 Hand formatting: match the file you are in

There is no formatter: Pint was rejected and removed from `require-dev`
(OQ-6, Decisions). The tree mixes `!$x`/`! $x`, `fn()`/`fn ()`,
column-aligned `=>` and both brace positions, and that mix stays. New and
changed lines follow the style of the file they are in; do not reformat
lines you did not change, and do not normalise a file's style in passing.

Check: `git diff` has no formatting-only hunks.

### 11.2 Typed constants, promoted constructors, `readonly`

`private const string CACHE_KEY`, `public function __construct(private
readonly TodoService $todoService) {}` — PHP 8.3/8.4 idioms used
consistently across the repo. No `declare(strict_types=1)` anywhere (0
files); do not start adding it file by file (Decisions).

### 11.3 Annotation blocks keep the blank `*` line before nested `@OA\JsonContent`/`@OA\Property`

The owner's shape (`TodoController.php:31-40`): blank ` *` after
`@OA\Response(` arguments and after the `allOf` line. Consistency is by
hand.

## 12. Architecture conventions

The shape of the app that the other sections assume. This is the still-valid
part of the policy set written on 2026-10-10 (`docs/API-CONVENTIONS.md` and
eight `docs/CONVENTIONS-*.md`, AI-written), re-verified line by line against
the code on 2026-10-13 and folded in here; the originals are deleted. Where
this section and anything older disagree, this section wins. What was
dropped or corrected is listed under Decisions.

### 12.1 A feature is a module under `app/Api/<Module>/`

Controllers, Requests, Services, Models, Resources, Factories, Jobs,
Commands, Notifications, Enums, DTOs, Tests — each a sub-folder, only the
ones the module needs (`Tags` has six folders, `Libraries` eleven; 21
modules today). Cross-module code lives in `app/Shared/` (`Services`,
`Helpers`, `Models`, `Enums`, `Exceptions`, `Notifications`, `Providers`).
`app/Dav/` (SabreDAV server), `app/Bots/` (Telegram) and `app/Mcp/` (MCP
server) are peers, not modules. There is no `app/Http`, `app/Models`, `app/Console`.

Request flow: route → controller → FormRequest → service → model →
resource → `ApiResponse`. Factories are co-located and wired with
`newFactory()` (`Todo.php:19-22`), carry a `forUser(User $user)` state
(44 of 55) and use `User::factory()` as the default owner
(`TodoFactory.php:28`).

### 12.2 One route file, Sanctum on everything but health and `auth/*`

`routes/api.php`: public `v1` group (`health`, nine `auth/*` routes
throttled by the six named limiters in
`app/Shared/Providers/AppServiceProvider.php:61-87`) and the
`auth:sanctum` group for everything else. `routes/web.php` has only the
Telegram webhook, the two DAV catch-alls and the old clipboard image URL
for apps up to 1.1.3 (Decisions, 2026-11-23). Token issuing lives in
`AuthService`; passkeys in `PasskeyService`; controllers read
`$request->user()` (212 uses) and never `auth()`.

### 12.3 Ownership: route binding resolves, `HandlesApiAuth` authorises

`app/Api/HandlesApiAuth.php`: `isResourceOwner($request, $resource)`,
`isAdmin`, `isSuperAdmin`. Every `show/update/destroy` and nested action
opens with `abort_unless(...)`, children are checked against their parent
(`TodoController.php:372-373`), and list queries start with `forUser`.
Shared data that is **not** per-user — `DevRequest` (community feature
requests, `isAdmin` for status changes, `DevRequestController.php:155`),
`Feed`/`FeedItem` (shared feed rows under per-user `FeedSubscription`) —
is the explicit exception; everything else has a `user_id`.

### 12.4 One envelope, one exception map

`App\Api\ApiResponse` builds every body (`success`, `message`, `data`,
`timestamp`, optional `meta` with `pagination` for paginators);
`bootstrap/app.php:41-90` renders exceptions on `api/*` into it. Sections 1
and 7 are the consequences.

### 12.5 Secrets through `DockerSecretHelper`, config through `config()`

`App\Shared\Helpers\DockerSecretHelper::get($id)` (`app/Shared/Helpers/DockerSecretHelper.php:7-20`)
returns `getenv($id)` when `APP_DEBUG=true`, otherwise the contents of the
file named by `$id_FILE`. It is called from four config files only
(`config/app.php`, `services.php`, `telegram.php`, `webpush.php`) — app
code reads `config('services.x.key')`. Nothing under `app/` calls `env()`
(0 hits); tests set a fixed app key and stub the AI key in
`tests/TestCase.php`. Values from the helper are never logged or committed.

### 12.6 Two databases; `pgsql` belongs to DAV

Default connection MariaDB for all module data; `pgsql` for the SabreDAV
tables and contact photos (`config/database.php`, DAV migration
`2025_12_08_161442_create_dav_tables.php` is driver-aware so tests can
remap it to SQLite). App migrations are additive, one per change, never
edited after deploy (`2026_05_20_000001_add_link_to_todos.php` is the
shape). Nothing outside `app/Dav` writes to `pgsql` except the two Contacts
repair commands (rule 5.5) and the DAV data migrations, each flagged and in
the `MigrationCompatibilityTest` allowlist
(`2026_11_13_000001_add_solyto_shared_to_calendarinstances.php`,
`2026_11_14_000002_recompute_event_occurrence_bounds.php`); changing the DAV
schema, backends or routes is flagged before it is done.

### 12.7 Background work: Redis queue, jobs in the module, schedule in `routes/console.php`

`config/queue.php` and `config/cache.php` default to `redis`; stores
`user_data` and `longterm` (survives deploys) are separate Redis databases.
Rules 9.1–9.4 give the shapes.

### 12.8 Domain modules don't call each other's services; entry points may

A domain module imports another module's **models** when it needs a relation
(`Todo` ↔ `Tag`, `CalendarEventTodo`), not another module's service.

Entry points and aggregators — `app/Bots` and the Widgets module
(`app/Api/Widgets`) — call module services directly, like controllers do,
and pass the `User` per call (rule 4.1). Each entry point is its own
adapter; there is no shared gateway class with caller-specific methods.
Logic that more than one caller needs lives in the owning module's service
(`TimeTrackingService`, `TodoService`, `CheckInService`) or, when it spans
modules, in a common `app/Shared` service such as `QuickAddService`.

`app/Mcp` is not such an entry point: it exposes the REST API, with tools
generated from the OpenAPI spec (section 2), and runs every tool call as an
internal request through the route (`McpDispatcher`), so middleware,
FormRequests, ownership checks and Resources apply as they do for the app.
It holds no domain logic and calls no module service (Decisions,
2026-12-21).

Exception: a module built on another module's domain may use that module's
service, in one direction only. Goal alerts are about goals, so
`AlertEvaluator` uses Goals' `GoalProgressService`; Goals never calls an
Alerts service. No cycles, and no reaching into another module for
unrelated logic. Moving a module's own logic to `app/Shared` just to satisfy
this rule takes it away from its owner.

### 12.9 Tests

Pest 4, three PHPUnit suites plus the Bots/DAV directories, in-memory
SQLite, `RefreshDatabase` applied to all module tests by `tests/Pest.php`.
What gets a test and how: `docs/TESTING.md`.

### 12.10 Localisation

User-facing copy (notifications, mails, bot replies) comes from
`resources/lang/{en,de,fr,es,it,ru,pl}` through `__()` / the `SolytoMessage` enum
(rule 9.4). API `message` strings in the envelope are English and are not
translated (Decisions).

New strings are written in `en` and translated by the `translator` agent
following `docs/I18N.md` (voice, placeholders, glossary), not improvised per
change.

The supported languages are `config('app.locales')`; code that checks or
picks a language reads that list instead of repeating it.

Check: `grep -rn "'en', 'de'" app` → 0.

### 12.11 Renaming a feature updates the stored navigation settings in PHP

`user_settings.navigation` is client-owned JSON, stored as a string, in two
formats that coexist (rows convert when the user next saves): legacy flat
`{"<featureKey>": bool}` and current
`{"visible": {"<featureKey>": bool}, "desktop": ["<slug>"]|null, "mobile": ["<slug>"]|null}`.
Feature keys (`checkIn`) and navigation slugs (`check-in`) are different
strings. A migration that renames a feature decodes each row, renames the
key in `visible` (top level for legacy rows) and the slug in `desktop` and
`mobile` (skipping `null`), and re-encodes it; `down()` does the reverse. No
string `REPLACE` on this column. A missed slug does not break the
navigation, but the user's custom position for that feature is lost.

Bad: `2026_01_31_220757_rename_tracker_to_check_in.php:32` matches only
`"tracker":`, so in the current format the order arrays keep `tracker`.

Good:

```php
$renameKey = fn (array $a) => array_combine(
    array_map(fn ($k) => $k === 'tracker' ? 'checkIn' : $k, array_keys($a)),
    $a,
);

DB::table('user_settings')->whereNotNull('navigation')->eachById(function ($row) use ($renameKey) {
    $nav = json_decode($row->navigation, true);
    if (! is_array($nav)) {
        return;
    }

    if (isset($nav['visible'])) {
        $nav['visible'] = $renameKey($nav['visible']);
        foreach (['desktop', 'mobile'] as $list) {
            if (is_array($nav[$list] ?? null)) {
                $nav[$list] = array_map(fn ($s) => $s === 'tracker' ? 'check-in' : $s, $nav[$list]);
            }
        }
    } else {
        $nav = $renameKey($nav);
    }

    DB::table('user_settings')->where('id', $row->id)->update(['navigation' => json_encode($nav)]);
});
```

Check: `grep -rln "REPLACE(navigation" database/migrations` lists only
`2026_01_31_220757_rename_tracker_to_check_in.php`.

## 13. API compatibility with older frontends

The web frontend is deployed in lock-step with the API. The F-Droid and
desktop builds are not: an installed app keeps calling the newest API with
the frontend code it shipped with. The oldest supported build is **1.0.15**,
the first F-Droid release (Decisions). The 1.0.15 → `main` check on
2026-10-14 found that the problems came from cleanups and a data backfill,
not from features: the health shape (`f3545db`) and the `.journal` folder
(`4648dd9`). Background: `docs/reports/frontend-backwards-compatibility-2026-10-14.md`.

### 13.1 An old frontend never breaks and never looks weird

Every change is checked against the oldest supported frontend. That build
must keep working, and it must not show anything the user can't make
sense of. "Doesn't return an error" is not enough: the `.journal` backfill
broke no request, but every 1.0.15 user would see an unknown folder they
can't rename or delete.

Check: the client contract tests are green (rule 13.6). Before a deploy,
also compare against the last release tag; for changes that tests can't
see (backfills, changed meaning), search the frontend's last released tag.

### 13.2 Additive changes are free; status codes are contract, messages are not

Always allowed: new endpoints, new response fields, new optional request
fields, looser validation. The 1.0.15 `ApiService`
(`solyto/app` `src/lib/services/ApiService.ts`) ignores unknown fields and
never reads an error body: any non-OK response becomes `null`/`false`. So
envelope `message` text can change freely. Status codes, the envelope keys,
and the type and nullability of an existing field cannot.

### 13.3 New kinds of data are opt-in

Data that an old frontend would show in a confusing way stays out of
existing endpoints. This covers system or hidden records, backfilled rows,
and new enum values in lists. It is delivered only when the client asks
for it, through a separate endpoint or an explicit parameter. Old builds
never ask, so they never see it. Filter every endpoint that exposes the
data, not only the obvious one. For example, hidden note categories must
be left out of `GET notes/categories`, and the notes inside them out of
`GET notes`.

Bad: `2026_10_10_000001_backfill_journal_categories.php` creates
`.journal` for every user, and `NoteCategoryService` lists it to every
client. Good: the plain list returns only visible categories, and the new
frontend asks for hidden ones separately (backlog).

### 13.4 Removing, renaming or re-typing happens in steps

1. Add the new field or endpoint next to the old one, and serve both.
2. The frontend switches to the new one.
3. Remove the old one in a later release, once no supported build reads it
   (rule 13.6 shows which builds do).

A destructive migration (drop, rename or convert a column) never ships
while a supported build still reads that column through the API.

Bad: recipe `ingredients` went from string to array, and the string
column was dropped in the same release
(`2026_07_24_120000_restructure_library_recipes`, 1.0.13 → 1.0.15). Good:
add an `ingredients_list` array next to `ingredients`, fill both, and drop
the string later.

### 13.5 A standards cleanup never changes the contract

Applying a rule from sections 1–12 to existing code keeps the response
shape that clients see. Where a rule and a supported client disagree, this
section wins and the rule gets an exception note.

Bad: `f3545db` moved the health body into `ApiResponse::success`
(rule 1.5), so `app` and `version` moved under `data`. The setup page of
every frontend (`solyto/app` `src/routes/setup/+page.svelte:37`) reads
them at the top level and can no longer add a self-hosted server.

### 13.6 Every field an old frontend reads has a client contract test

`tests/Unit/ClientContractTest.php` pins the fields that supported
frontend builds read. Each test names the oldest build that needs it. A
red contract test means the API change is wrong, not the test. How to
write these tests: `docs/TESTING.md` → Client contract tests.

Check: `php artisan test tests/Unit/ClientContractTest.php`.

### 13.7 Release and deploy

- **Supported builds** are released frontend tags from the oldest supported
  one (Decisions) onwards. An unreleased frontend `main` is not a
  supported build: it can change freely, as long as it matches the API by
  its own release.
- **Tags are linear.** Tags are cut only from `main`, or from a release
  branch that is merged back, so every tag is an ancestor of the next. Tag
  `1.0.14` sits on the unmerged `authors` branch, so "older than" between
  versions is meaningless for it.
- **Order:** API first, then the web frontend, which deploys in
  lock-step. Anything a new frontend needs from the API (an endpoint, a
  CORS header) is deployed before that frontend is released or sent to
  F-Droid.
- **Gate:** run `make check` (`composer test` and `composer analyse`)
  before deploying from the deployment repo. If it is red, don't deploy. Make the change additive
  (13.2–13.4), or have the owner decide to drop the build that the failing
  test protects.
- **Dropping a build** is the owner's decision, based on the active
  installs per `client_version` once those are recorded. Then:
  1. Update the oldest supported build in Decisions.
  2. Delete the contract tests that only the dropped build needed (13.6).
  3. Regenerate the migration baseline at the new oldest tag.
  4. Remove what 13.4 kept for the dropped build, in a normal release.

---

## Decisions

- **Older frontends stay supported, starting at 1.0.15** (2026-10-14):
  1.0.15 is the first F-Droid release and the oldest build the API must
  serve (section 13). Dropping support for a build is the owner's
  decision. Compatibility comes from additive changes inside `v1`; there
  is no `v2` and no second API deployment.
- **Withdrawn break: clipboard images in builds up to 1.1.3**
  (accepted 2026-11-16, job `maintain_pdf-clipboards`; withdrawn 2026-11-23,
  owner decision): `2026_11_16_120001_move_clipboard_images_to_private_disk`
  moved images off the public disk. Builds 1.0.0–1.1.3 show them only from
  the public storage URL, so the whole image clipboard was unusable there,
  not just the thumbnails. Since 2026-11-23 the API serves exactly those URLs
  again (`routes/web.php`, `ClipboardController::legacyImage`; nginx hands
  `/storage/user/{user}/clipboard/{32 hex}.{ext}` to the API), reading the
  private disk, without login as before 1.1.4: the random name is the key.
  Remove route and nginx rule once builds up to 1.1.3 are no longer served.
- **Accepted break: budget totals in builds up to 1.1.3**
  (2026-11-17, owner decision; job `degree_budget-items-…`, `tasks.md`):
  quarterly and yearly budget items appear in the plain budget list. Builds
  up to 1.1.3 read every value as monthly, so their monthly totals are wrong
  once a user sets another interval; 1.1.4 is the first build that reads
  `interval`. An exception to rules 13.1 and 13.3, not a
  precedent.
- **The frontend sends its version** (2026-10-14): from the next frontend
  release on, every request carries `X-Client-Version: <major.minor.patch>`.
  The API records it per token, and it may later reject builds below a
  minimum with a 426. A request without the header is always accepted,
  because builds up to 1.0.15 send none (backlog: `client-version-header`,
  `client-minimum-version`).
- **Plugins live in `app/Plugins/`, not in `app/Api/`** (2026-10-14): a
  plugin is something a user turns on, with their own credentials if
  needed (AI first). Modules may call plugin services; rule 12.8 only
  covers module-to-module calls (backlog: `user-plugins-storage`).
- **Entry points call module services directly** (2026-11-21, owner
  decision; job `remarkable_dissolve-the-integrationgateway`): the bot and
  the widgets each call the owning module's services, as controllers do;
  the user-holding `IntegrationGateway` is dissolved. Domain modules still
  don't call each other's services (rule 12.8). The MCP tools did too until
  2026-12-21 (next entry).
- **The MCP server exposes the REST API, generated from the spec**
  (2026-12-21, owner decision; job
  `testa_generate-the-mcp-tools-from-the-openapi-spec`): `app/Mcp` has one
  tool per exposed operation, built at runtime from the OpenAPI spec
  (`McpToolGenerator`), and runs each call as an internal request to the
  route as the token's user (`McpDispatcher`). It holds no domain logic and
  calls no module service; what to leave out is `config/mcp.php` and
  `x={"mcp": false}` (rule 2.10). The hand-written tools and their
  `sharedRules()` exception to rule 3.4 are gone. `app/Mcp` is a peer folder
  (12.1); the endpoint lives in `routes/ai.php` (1.4) behind its own
  admin-only tokens (`mcp_tokens`, `AuthenticateMcpToken`), not Sanctum;
  a token can be read-only (`app:mcp:token --read-only`). The bot and the
  widgets keep calling services (previous entry).
- **OpenAPI annotations are checked, not just reviewed** (2026-12-21, job
  `chrissy_openapi-spec-descriptive-enough-for-llms`): once the spec drives
  the MCP tools, a body annotation that disagrees with its FormRequest is a
  tool that can never succeed, so the drift is tested
  (`OpenApiRequestBodyDriftTest`) instead of left to a 422 the model has to
  recover from. The description audit (`OpenApiLlmAuditTest`) keeps an empty
  baseline. Both are tests, not artisan commands, so `composer test` runs
  them on every change (rules 2.6–2.10).
- **Reference module is `app/Api/Todos/`.** Owner's statement (job
  `online`, 2026-10-10); when a rule and the Todos code disagree it is listed
  under Open questions, not silently resolved either way.
- **No inline `$request->validate()`** (2026-10-14, replaces "allowed for
  ≤ 3 fields"): every endpoint that validates input has a FormRequest
  (rule 3.1).
- **Calendar sharing is restricted to friends** (OQ-7, 2026-10-14):
  `ShareCalendarRequest::after()` rejects non-friends and self with a 422 on
  `friend_id`. Where that check lives is left as is for now.
- **Nobody files a dev request in someone else's name** (OQ-8,
  2026-10-14): `created_by_user_id` is not accepted from the request; the
  service sets it from the authenticated user (rule 3.2).
- **No `authorize()` in FormRequests.** Ownership is `HandlesApiAuth` in the
  controller.
- **`LoginRequest::authenticate()` stays** (Breeze pattern); no other request
  gets behaviour.
- **Deletes return 200 with `data: null`**, not 204 — the frontend expects the
  envelope.
- **No `strict_types`.** 0 files today; adding it piecemeal creates two
  dialects.
- **Casts via `$casts` property** (45 files); `casts()` only where it already
  is.
- **`scopeForUser` is the tenant scope**; no global scopes, no policies, no
  repositories.
- **`SerializesModels`**: default for new jobs is ids in the constructor (as
  `ProcessExport`); the trait is the fallback when a model must be passed.
- **`@OA` operation paths are relative to the server URL `/api/v1`**
  (OQ-1, 2026-10-13): `path="/todos"` (rule 2.1).
- **422 validation errors reference `ValidationErrorResponse`** (OQ-2,
  2026-10-13): the schema stays because `errors` is always filled on a
  validation 422; `ErrorResponse` is for other errors (rule 2.4).
- **Rule 4.4 applies to the reference module** (OQ-3, 2026-10-13):
  `TodoService` has `forgetUser()` like every other service.
- **The four Libraries genre CRUDs stay as they are** (OQ-4, 2026-10-13):
  no parameterised `LibraryGenreService`; the duplication is accepted over a
  new abstraction (rule 4.7).
- **Dependabot stays composer-only until the owner adds npm**. Tooling
  (2026-10-13): Larastan is adopted (level 5, `phpstan.neon`, `app/Dav`
  and test directories excluded (2026-10-14), existing errors in
  `phpstan-baseline.neon`; run `composer analyse`, one process capped at
  500M). A Pint config, CI, npm in Dependabot and
  a coverage driver were not approved.
- **No Pint** (OQ-6, 2026-10-14): no `pint.json`, no repo-wide run, and
  `laravel/pint` is removed from `require-dev`. Formatting is by hand,
  matching the file you are in (rule 11.1).
- **The old policy set** (`docs/API-CONVENTIONS.md` + eight
  `docs/CONVENTIONS-*.md`, AI-written 2026-10-10) is folded into section 12
  and deleted; where it and this document disagree, this document wins.
  What was dropped or corrected is listed at the end of section 12.
- This document must stay correct and may carry counts and line numbers as
  long as they will not go stale within weeks; no per-class inventories.
- **Envelope `message` strings stay English** and untranslated; they are
  for developers and logs, the frontend renders its own copy.
- **Operator alerts are not user-facing messages under rule 9.4**
  (2026-10-14): notifications sent to the instance operator's ntfy topic
  extend `App\Shared\Notifications\AdminNotification`, not
  `BaseNotification`, and use English literals instead of lang keys, like
  the envelope messages (12.10). The reader is the operator, not a user.
  This covers only `AdminNotification` subclasses; every notification a
  user receives still follows 9.4.
- **From the old policy set, dropped or corrected on 2026-10-13:**
  - "`HasUuids` + `HasFactory` are the two traits on app models" — wrong
    for 30 of 52 models; UUID vs auto-increment follows the migration (5.4).
  - "All feature data is per-user" — `DevRequest` and `Feed`/`FeedItem`
    are shared by design (12.3).
  - "Jobs: constructor only carries identifiers … `RefreshCalendarCache`
    takes the `User`" — the example contradicted the rule; 9.1 is the rule
    (the four `User`-carrying jobs were fixed in `ca1627b`).
  - "`@OA` `path` is `/v1/<route>`" — stated as if settled; 186 of 268
    operations use `/api/`, and neither matches `@OA\Server`. Was OQ-1; decided: relative to `/api/v1` (rule 2.1).
  - "Pint is the style enforcer; run `./vendor/bin/pint --dirty`" — Pint has
    never been run on this tree (`tooling-report.md`); Pint is rejected (OQ-6), see 11.1.
  - "Repo-wide suites live in `tests/Unit` and `tests/Feature`" and
    "`tests/Feature` tests declare `RefreshDatabase` per file" —
    `tests/Feature/` contains only `Pest.php`; corrected in `TESTING.md`.
  - "The `cache->forget` repetition in `create()`/`update()` is the accepted
    pattern because the two paths differ in the details" — the lines are
    byte-identical; rule 4.4 says extract (OQ-3: the reference module too).
  - "`IntegrationGateway` guards every call with `checkAuth()`" —
    `detect()` is deliberately unauthenticated (content detection needs no
    user); 12.8 said "every user-bound method". Superseded on 2026-11-21:
    the gateway is dissolved (Decisions, rule 12.8).
  - "`whenLoaded` … never `$this->category` without it" — kept as 6.1, with
    the three violations named instead of asserted away.
  - "Validation is the first line of defense … existence via `exists:`" —
    `exists:` is not an ownership check; replaced by 3.2 (scoped in
    `d48f7b9`).
  - The ten-rule "golden rules" list, the checklists at the end of each old
    doc and the module anatomy tree are not carried over; sections 1–12
    cover them with file references.

## Open questions

None at the moment.
