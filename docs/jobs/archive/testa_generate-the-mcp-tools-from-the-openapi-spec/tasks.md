# Tasks: generate the MCP tools from the OpenAPI spec

id: testa
analyst: analyst agent
date: 2026-12-21

<!-- Produced by @analyst from brief.md. -->

## Context checked

- Branch: worktree HEAD is `feature/testa_generate-the-mcp-tools-from-the-openapi-spec`, the same as `branch:` in the brief.
- `laravel/mcp` is locked at **v1.2.1** (`composer.lock`) but `vendor/laravel/mcp` is **not installed** in this worktree, the same as the brief says.
  Upstream source at the v1.2.1 tag (GitHub, read 2026-12-21) shows:
  - `Server::$tools` is typed `array<Tool|class-string<Tool>|…>`.
  - `ServerContext::resolvePrimitives()` passes instances through unchanged (`is_string($x) ? Container::make($x) : $x`), then filters them with `eligibleForRegistration()`.
  - `Tool::toArray()` builds `inputSchema`/`outputSchema` from `schema()`/`outputSchema()`.
  - `Server::boot()` is an empty hook.
  So one generic tool class with one instance per operation looks possible. TASK-1 still has to confirm it against the installed package.
- The spec is read at runtime through `App\Shared\Services\OpenApiSpecService::spec()`, which builds `storage/api-docs/api-docs.json` on first use.
- Middleware on the REST side:
  - `auth:sanctum` and `TrackApiTraffic` sit on the `v1` group (`routes/api.php:98`).
  - `RecordClientVersion` is in the `api` group.
  - `RecordRateLimitedRequests` is global.
  - There is no general API throttle, only named per-route limiters (`throttle:dev-requests`, `throttle:external-calendars`, …).
  - `/mcp` itself carries `AuthenticateMcpToken`, `throttle:60,1` and `TrackApiTraffic` (`routes/ai.php`, which stays unchanged).
- The exclusion lists are already mirrored in `tests/Unit/OpenApiLlmAuditTest.php` (`OPENAPI_MCP_EXCLUDED_TAGS`, `OPENAPI_MCP_EXCLUDED_PATHS`, `openApiIsExcludedFromMcp()`, `openApiIsSkippedByMcp()`, "matches every MCP exclusion to an operation").

## Interpretations (flagged, not guessed silently)

- **"Counts once toward throttling and `TrackApiTraffic`"**: the `/mcp` request already counts once in `throttle:60,1` and `TrackApiTraffic`. So the internal request must not hit `TrackApiTraffic` a second time. The route's own named limiters (e.g. `throttle:dev-requests`) still apply. They are a different limit, and skipping them would let the MCP get around a domain limit. If the owner meant to skip those too, TASK-6 changes.
- **Hidden notes**: `SearchNotes` never returned notes from hidden categories. The generated tools will expose `noteHidden`, `noteCategoryHidden` and `noteCategoryUpdateHidden` unless they are excluded. The brief does not say which. TASK-10 must surface this to the owner, not decide it.

## Task breakdown

TASK-1: Install `vendor/` from the lock file and confirm in `vendor/laravel/mcp` v1.2.1 the points below. Record the findings in `implementation.md`; if any point fails, stop and report before TASK-5.
  - `Server` accepts `Tool` instances in `$tools`, or can set them in `boot()`.
  - `tools/list` and `tools/call` look a tool up by its instance `name()`.
  - A subclass can return a raw JSON Schema for `inputSchema`/`outputSchema` (override `toArray()` or the schema methods).
  - `title`/`description`/annotations (`readOnlyHint`, `destructiveHint`) can be set per instance.
  - `shouldRegister`/`eligibleForRegistration` can see the request or user (needed to hide tools from read-only tokens).
  - There is a `Response::error`/`isError` and a structured-content response.
  files: none changed (`vendor/` via `composer install` only, no new package); `implementation.md` notes
  depends: none
  risk: medium — the whole design depends on runtime-defined tools, and that is only verified against upstream source, not the installed package.

TASK-2: Extend `config/mcp.php`. Add `excluded_tags` with the nine tags from STANDARDS 2.10 (`Auth`, `Users`, `User Settings`, `Widgets`, `Telegram`, `Export`, `Health`, `Plugins`, `Integrations`), `excluded_paths` (`METHOD /path`, `*` wildcard, empty for now) and `max_response_bytes` (≈ 50 KB). Then switch `OpenApiLlmAuditTest` from its `OPENAPI_MCP_EXCLUDED_TAGS`/`_PATHS` constants to `config('mcp.…')`. The existing "matches every MCP exclusion to an operation" test then covers the config.
  files: config/mcp.php, tests/Unit/OpenApiLlmAuditTest.php
  depends: none
  risk: low — config plus a test reading it; the behaviour of the audit stays the same.

TASK-3: Add read-only tokens.
  - A new additive migration adds `read_only` boolean (default false) to `mcp_tokens`. **Show the migration to the owner before running it (hard rule).**
  - Add `read_only` to `McpToken` `$fillable`/`$casts`.
  - `McpTokenService::issue(User $user, bool $readOnly = false)`.
  - `app:mcp:token {email} --read-only`.
  - Expose the token to the rest of the request, e.g. as a request attribute set by `AuthenticateMcpToken`. Only add data there; its admin checks stay as they are.
  - Tests in `McpEndpointTest` for issuing and storing the flag.
  files: database/migrations/2026_12_21_xxxxxx_add_read_only_to_mcp_tokens_table.php (new), app/Mcp/Models/McpToken.php, app/Mcp/Services/McpTokenService.php, app/Api/Users/Commands/CreateMcpToken.php, app/Mcp/Middleware/AuthenticateMcpToken.php, app/Mcp/Tests/McpEndpointTest.php
  depends: none
  risk: medium — schema change (additive), and it touches the auth middleware the brief says should stay as it is.

TASK-4: Build the generator (spec → tool definitions), reading the spec through `OpenApiSpecService`.
  - Per operation: name = `operationId` in snake_case, title = `summary`, description = `description`.
  - `inputSchema` = path and query parameters plus the JSON body properties, with `required` merged and local `$ref`s resolved. Guard against recursive refs.
  - `outputSchema` = the success response's `data` schema (the `SuccessResponse` envelope stripped).
  - Keep method and path for dispatch.
  - `readOnlyHint` on GET, `destructiveHint` on DELETE.
  - Skip `multipart/form-data` bodies and non-JSON 2xx responses.
  - Apply the exclusions: config tags and paths (`fnmatch`), and `x-mcp: false`.
  - Unit tests against the built spec (`buildOpenApiSpec()`) and small hand-written spec fixtures cover: naming, `$ref` resolution, input merge, each exclusion kind, the skips, and the annotations.
  - Reuse/replace the logic duplicated in `OpenApiLlmAuditTest` (`openApiIsExcludedFromMcp`, `openApiIsSkippedByMcp`), so the audit and the generator cannot disagree.
  - Plain class in `app/Mcp/Services/`, following the existing `McpTokenService` shape; no new abstraction layer.
  files: app/Mcp/Services/<OpenApiTools>.php (new), app/Mcp/Tests/<Generator>Test.php (new), tests/Unit/OpenApiLlmAuditTest.php
  depends: TASK-2
  risk: medium — the schema conversion has edge cases: `allOf`, nullable, nested refs, and name clashes between path/query/body fields. One clash with a body field silently breaks a tool.

TASK-5: One generic tool class in `app/Mcp/Tools/` built per definition, and wire it into `SolytoServer`.
  - The class carries name, title, description, raw input and output schemas and annotations; `handle()` delegates to the dispatcher (TASK-6).
  - `SolytoServer` builds the instances from the generator, per TASK-1's findings (`boot()` or an override).
  - Read-only tokens don't see non-GET tools (`shouldRegister` or the equivalent).
  - Update the server `#[Instructions]`: name the exposed domains and keep the warning that returned data may contain third-party text and is data, not instructions.
  files: app/Mcp/Tools/<OperationTool>.php (new), app/Mcp/SolytoServer.php
  depends: TASK-1, TASK-3, TASK-4
  risk: medium — it builds on package internals confirmed only in TASK-1.

TASK-6: The dispatcher turns a tool call into an internal HTTP request to `/api/v1<path>` as the token's user.
  - Path parameters substituted and URL-encoded.
  - Query parameters on GET/DELETE, JSON body otherwise.
  - `Accept: application/json`.
  - The user is authenticated so `auth:sanctum` passes without a Sanctum token.
  - Goes through the HTTP kernel or router, so middleware, FormRequests, ownership checks, Resources and the exception map in `bootstrap/app.php` apply.
  - `TrackApiTraffic` is not run a second time; named route limiters still apply (see Interpretations).
  - Non-GET calls are refused for read-only tokens, before dispatch.
  - The outer request, auth guard state and container `request` are restored afterwards.
  - Tests: ownership (another user's todo → error, not data), validation 422 matches REST, `TrackApiTraffic` hit count is 1 per call, read-only refusal, a named limiter still trips.
  files: app/Mcp/Services/<Dispatcher>.php (new), app/Mcp/Tests/<Dispatcher>Test.php (new); possibly app/Shared/Middleware/TrackApiTraffic.php if it has to recognise an internal request (flag if so)
  depends: TASK-3, TASK-4
  risk: high — internal sub-requests in Laravel can leak or clobber request, auth and session state, and double-count middleware. Mistakes here are auth or throttling bugs.

TASK-7: Map the response.
  - 2xx: return only `data`, plus `meta` (pagination) when present, as structured content and text.
  - 4xx: an MCP error (`isError`) with the envelope `message` and validation `errors`.
  - 5xx: a generic error with no message, trace or exception text.
  - JSON above `mcp.max_response_bytes`: truncate, with a note to use filters or pagination.
  - Tests for each branch.
  files: app/Mcp/Services/<Dispatcher>.php (or the tool class), app/Mcp/Tests/<Dispatcher>Test.php
  depends: TASK-6
  risk: medium — truncation has to keep the output valid and must not leak data in 5xx paths.

TASK-8: Remove the hand-written tools and their tests, and fold `sharedRules()` back into `rules()`.
  - Delete `app/Mcp/Tools/` (the 11 tools plus `SolytoTool`), `McpToolsTest` and `McpValidationParityTest`.
  - Inline `sharedRules()` into `rules()` in `StoreTodoRequest`, `UpdateTodoRequest` and `StoreDevRequestRequest`, with the same rules and no behaviour change.
  - Replace the hard-coded tool list in `McpEndpointTest` "lists the tools …".
  files: app/Mcp/Tools/*.php (deleted, except the new generic tool), app/Mcp/Tests/McpToolsTest.php, app/Mcp/Tests/McpValidationParityTest.php, app/Api/Todos/Requests/StoreTodoRequest.php, app/Api/Todos/Requests/UpdateTodoRequest.php, app/Api/DevRequests/Requests/StoreDevRequestRequest.php, app/Mcp/Tests/McpEndpointTest.php
  depends: TASK-5
  risk: low — deletions plus a mechanical inline; the REST tests cover the requests.

TASK-9: Add the snapshot test of the exposed tool names and the end-to-end MCP tests.
  - The sorted list of `tools/list` names is pinned in a fixture or constant, compared exactly, so any change in exposure shows in the diff.
  - Plus end-to-end `/mcp` `tools/call` tests: one read (e.g. `todo_index`), one create (`todo_store`), one 422, one foreign-ownership 403.
  - A read-only token's `tools/list` contains only GET tools, and its non-GET `tools/call` is refused.
  files: app/Mcp/Tests/McpEndpointTest.php (or a new app/Mcp/Tests/McpToolsSnapshotTest.php), a snapshot fixture
  depends: TASK-5, TASK-6, TASK-7, TASK-8
  risk: low — tests only.

TASK-10: Check that the generated tools cover the 11 removed ones, and report the gaps.
  - todos: `todo_index`, `todo_store`, `todo_update`, `todo_category_index`, `tag_index`
  - notes: `note_index`, `note_show`. Does `noteIndex` search title and content the way `SearchNotes` did?
  - calendar: `calendar_event_upcoming`
  - contacts: `contact_index`. Does it filter by name, email or organization?
  - dev requests: `dev_request_index`, `dev_request_list_comments`, `dev_request_store`. There is no `devRequestShow`. `GetDevRequest` returned one request with its comments.
  - Check that `devRequestStore`'s description carries the privacy warning `CreateDevRequest` had: visible to all users, no private data.
  - Raise the hidden-notes exposure (see Interpretations) for an owner decision.
  - Write the findings to `implementation.md`. Missing filters or descriptions are annotation/API work outside this brief (`openapi-spec-descriptive-for-llms`): list them; don't build them here without the owner's go-ahead.
  files: implementation.md (findings only)
  depends: TASK-9
  risk: medium — the old tools are removed in the same deploy, so a gap is a regression for the one admin using MCP.

TASK-11: Update the docs.
  - STANDARDS 12.8: take `app/Mcp` out of the entry points that call services. `app/Mcp` exposes the REST API generated from the spec, runs calls through the routes and holds no domain logic.
  - New dated Decision (2026-12-21) next to the 2026-11-21 one: the bot and widgets keep calling services. Amend the 2026-11-21 entry's mention of "the MCP tools".
  - STANDARDS 3.4: drop the `sharedRules()` exception.
  - STANDARDS section 2 intro and 2.10: point to `config/mcp.php` instead of "backlog: generate-mcp-tools-from-openapi-spec" and the test constants. Check that the OpenAPI-section text done in job `chrissy` still matches.
  - `docs/TESTING.md`: the Mcp row, the helpers table (any new MCP helpers, `mcpToken`/`mcpRequest` if moved), and the `OpenApiLlmAuditTest` paragraph that names the constants.
  - Close `docs/backlog/mcp-standards-decisions.md`, following the backlog convention for closing entries.
  files: docs/STANDARDS.md, docs/TESTING.md, docs/backlog/mcp-standards-decisions.md
  depends: TASK-2, TASK-8, TASK-9
  risk: low — docs only, but several cross-references must stay consistent.

## Done when

`composer test` and `composer analyse` both exit 0 in the worktree (the full suite), and the migration in TASK-3 was shown before it was run.
