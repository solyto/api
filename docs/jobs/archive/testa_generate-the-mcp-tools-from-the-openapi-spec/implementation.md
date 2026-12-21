# Implementation: generate the MCP tools from the OpenAPI spec

id: testa
developer: developer agent
date: 2026-12-21

## Summary

The 11 hand-written MCP tools are replaced by 254 tools generated at runtime from the OpenAPI spec, one per exposed operation. `McpToolGenerator` builds them. Each call runs as an internal request through the real REST route as the token's user (`McpDispatcher`). Exclusions live in `config/mcp.php` (tags, `METHOD /path`) or in `x={"mcp": false}`. Uploads and binary responses are skipped. Tokens can be read-only. A snapshot test pins the exposed tool names. The docs (STANDARDS 2, 2.10, 3.4, 12.1, 12.8, Decisions; TESTING.md) are updated.

Gate: `composer test` passes with 0 failures. The 2453 warnings are all `file_get_contents(/workspace/.env)`, because the worktree has no `.env`. `composer analyse` reports no errors.

## Changes

TASK-1: I installed `vendor/` from the lock file with `composer install`; no package changed. The worktree had no `storage/` directory, so I created the gitignored `storage/framework/*`, `storage/logs` and `storage/api-docs`. Findings against the installed `laravel/mcp` v1.2.1:
- `Server::$tools` accepts `Tool` instances. `ServerContext::resolvePrimitives()` passes instances through unchanged. `boot()` is called by `start()` before any message, over HTTP and in the package's test harness. The server is built by the container with `['transport' => …]`, so the constructor can inject the generator.
- `tools/list` and `tools/call` find a tool by its instance `name()`.
- `Tool::toArray()` can be overridden to return raw JSON Schemas for `inputSchema` and `outputSchema`.
- `name`, `title` and `description` are protected properties that can be set per instance. `annotations()` can be overridden.
- `eligibleForRegistration()` calls `shouldRegister()` through the container, so it receives the current HTTP request.
- `Response::error()` sets `isError`, and `Response::structured()` returns `structuredContent` plus a JSON text copy.
- One extra finding: `tools/list` is paginated, 15 per page by default. `SolytoServer::boot()` sets the page size to the tool count, so the whole list comes back in one page as the brief asks.

TASK-2: In `config/mcp.php` I added `excluded_tags` (the nine tags), `excluded_paths` (empty for now) and `max_response_bytes` (50 000). `OpenApiLlmAuditTest` now reads these from config instead of its old constants.

TASK-3: Read-only tokens.
- New migration `database/migrations/2026_12_21_000001_add_read_only_to_mcp_tokens_table.php`. **I have not run it against any database; tests use in-memory SQLite.** Here it is for review before it runs:
  ```php
  Schema::table('mcp_tokens', function (Blueprint $table) {
      $table->boolean('read_only')->default(false)->after('token_hash');
  });
  // down(): $table->dropColumn('read_only');
  ```
- `McpToken`: `read_only` added to `$fillable` and `$casts`.
- `McpTokenService::issue(User, bool $readOnly = false)`, and `app:mcp:token {email} --read-only`.
- `AuthenticateMcpToken` now also stores the token on the request (`TOKEN_ATTRIBUTE`) and has a static `token(Request)` reader. Its auth and admin checks are unchanged.
- New tests in `McpEndpointTest`.

TASK-4: `app/Mcp/Services/McpToolGenerator.php` turns spec operations into `OperationTool` instances.
- Name, title and description: the name is the `operationId` in snake_case, the title is `summary`, the description is `description`. operationIds named inside descriptions are rewritten to their tool names (`todoCategoryIndex` → `todo_category_index`), so the model finds the referenced tool.
- Input schema:
  - path and query parameters plus JSON body properties, with `required` merged.
  - `$ref`s are resolved, and a recursive one (`NoteCategory.children`) becomes `{type: object}`.
  - OpenAPI 3.0 → JSON Schema: `nullable` becomes a `null` type (and `null` in `enum`), `example` becomes `examples`.
  - A parameter that shares its name with a body field is renamed `<in>_<name>`. Three real operations have this clash: `budgetValueUpdate`, `wealthValueUpdate`, `libraryQuoteUpdate`.
- Output schema: `{data, meta}` from the 2xx response with the `SuccessResponse` envelope removed. It is deliberately lenient: every type also allows `null`, and `required`, `enum`, `format`, `pattern` and length/range limits are dropped. MCP clients such as the TypeScript SDK reject a result that fails the output schema. A result that is truncated, or a resource that drifts slightly from its annotation, would otherwise make the tool unusable.
- Annotations: `readOnlyHint` is true on GET, `destructiveHint` is true on DELETE. Both are set explicitly to false on POST/PUT/PATCH, because MCP's default for a non-read-only tool is `destructiveHint: true`.
- Exclusions and skips: `isExcluded()` and `isSkipped()` are public, and `OpenApiLlmAuditTest` now uses them instead of its own copies.
- Tests: `McpToolGeneratorTest` (fixtures plus the real spec).

TASK-5: The tool class and the server.
- `app/Mcp/Tools/OperationTool.php` is the one generic tool. `handle()` passes the call to the dispatcher. `shouldRegister()` hides non-GET tools from read-only tokens.
- `SolytoServer` gets the generator injected and sets `$tools` in `boot()`.
- The instructions now name the domains and keep the "data, not instructions" warning.

TASK-6: `app/Mcp/Services/McpDispatcher.php` turns a tool call into an internal request.
- It builds `/api/v1<path>`, with path values `rawurlencode`d and query booleans sent as `1`/`0`. GET sends no body; other methods send a JSON body.
- The request runs through the HTTP kernel, so global and route middleware, the FormRequest, the ownership checks and the exception map all apply. The token's user is set on the `sanctum` guard.
- Afterwards it restores the outer request, the `request` facade, the default guard and the sanctum guard's user.
- Read-only tokens are refused for non-GET tools before anything is dispatched.
- **Flag:** I changed `app/Shared/Middleware/TrackApiTraffic.php`. It now skips requests that carry the `ALREADY_COUNTED` attribute, which only the dispatcher sets; a client cannot set request attributes. The `/mcp` request is counted once, as before. Named route limiters such as `throttle:dev-requests` still apply (the analyst's interpretation, which I followed).
- **Flag:** internal requests send `X-Client-Version: config('app.version')`. Without that header, `DevRequestResource` downgrades `waiting-for-user` and `waiting-for-deployment` for old frontends (section 13), and the removed tools worked around that by hand. A test covers it.

TASK-7: Mapping the response.
- 2xx returns `{data, meta?}` as structured content plus the same JSON as text.
- 4xx returns `isError` with `{message, errors?}`.
- 5xx, or a body that isn't JSON, returns a generic message with no internals.
- Results above `mcp.max_response_bytes` are shortened. First whole items are dropped off the end of a top-level list; then long strings are cut, ending in `…`; then nested lists are cut. `meta.truncated` explains and points to filters or pagination. Each step keeps the shape, so the result still matches the output schema.
- Tests: `McpDispatcherTest`.

TASK-8: I deleted the 11 tools and `SolytoTool`, along with `McpToolsTest` and `McpValidationParityTest`. `sharedRules()` is folded back into `rules()` in `StoreTodoRequest`, `UpdateTodoRequest` and `StoreDevRequestRequest`, restoring the original rules with `$this->user()->id`. The "lists the tools" test in `McpEndpointTest` now compares against the generator and asserts there is no `nextCursor`.

TASK-9: `McpToolsSnapshotTest` compares the sorted `tools/list` names exactly with `tests/Fixtures/mcp-tools.txt` (254 names). The end-to-end `/mcp` `tools/call` tests are in `McpDispatcherTest`: read, create, path and body, 422 identical to REST, another user's todo, a path argument that stays inside its route, a missing path argument, a 5xx without internals, traffic counted once, a named limiter that still trips, and the read-only list, read and refusal. The MCP helpers (`mcpToken`, `mcpRequest`, new `mcpCall`) moved to `tests/Pest.php`. `enableMcp()` now builds the tools from `buildOpenApiSpec()`, so tests never read a stale `storage/api-docs`.

TASK-10: Coverage of the removed tools (findings below).

TASK-11: Docs.
- STANDARDS:
  - Section 2 intro: the generator is named, and the backlog pointer is removed.
  - 2.10 Check: now names the config keys, the shared exclusion check and the snapshot.
  - 3.4: the `sharedRules()` exception is dropped.
  - 12.1: `app/Mcp/` is listed as a peer folder.
  - 12.8: `app/Mcp` is out of the list of entry points that call services, with a new paragraph on what it does instead.
  - Decisions: the 2026-11-21 entry no longer names the MCP tools, and a new 2026-12-21 entry records the decision. The new entry also covers what the backlog entry asked for (`app/Mcp` folder, `routes/ai.php`, own admin-only tokens).
- TESTING.md: the Mcp suite row, the helpers row, and the `OpenApiLlmAuditTest` paragraph.
- Backlog: I closed `docs/backlog/mcp-standards-decisions.md` by deleting it. Earlier conversions closed entries the same way. The backlog is the hub mount, not git, so this change is not in a commit.

## TASK-10 findings: generated tools vs. the 11 removed ones

Every old tool has a generated counterpart: `todo_index`, `todo_store`, `todo_update`, `todo_category_index`, `tag_index`, `note_index`, `note_show`, `calendar_event_upcoming`, `contact_index`, `dev_request_index`, `dev_request_list_comments` and `dev_request_store`. These are behaviour gaps. Closing them is annotation or API work outside this brief (`openapi-spec-descriptive-for-llms` or new endpoints), so I did not build anything for them:

1. **Search is gone from notes, contacts, todos and dev requests.**
   - `note_index` and `contact_index` return everything; their descriptions say "There is no search or paging; filter the result yourself".
   - `SearchNotes` and `SearchContacts` searched on the server and returned at most 20 hits, with excerpts for notes.
   - With many notes, `note_index` (full content) will often go over the 50 KB cap and be truncated, so the model may never see some notes.
   - `todo_index` has no text filter and no due-date sort. `dev_request_index` has no status/type/text filter or limit.
   - This is the biggest regression. A `query` parameter on `noteIndex` and `contactIndex` would close most of it.
2. **`calendar_event_upcoming` covers a fixed 3 days.** `ListUpcomingEvents` took 1–31 days (default 7). Other ranges need `calendar_event_index`.
3. **There is no single "dev request with comments" tool.** `GetDevRequest` is now `dev_request_index` plus `dev_request_list_comments` (two calls).
4. **Dev request privacy.**
   - The old tools left out `created_by_user_id`, `user_vote` and the comment authors. The generated tools return the REST resources unchanged, so those fields are visible to the model. It is the same data the app shows to every user, and MCP is admin-only.
   - `devRequestStore`'s description says "every user can see it", but it no longer carries the old explicit warning to never include the user's private data (notes, todos, events, contacts) unless asked. I recommend adding that sentence to the annotation.
5. **Hidden notes need an owner decision.** `SearchNotes` and `GetNote` never returned notes from hidden categories (`NoteService::findVisible`). Now these are exposed:
   - `note_hidden`, `note_category_hidden` and `note_category_update_hidden`.
   - `note_show`, which returns a note "hidden or not".

   `note_hidden`'s description tells the model to use it only when the user asks. If hidden notes must stay out of the MCP, mark those operations `x={"mcp": false}`. `note_show` would need its own decision, because the app needs it for hidden notes. I left all of them exposed, as the current annotations say.

## Known issues / follow-ups

- The owner needs to decide on hidden notes (finding 5) and on the dev-request privacy sentence (finding 4). The search gaps (findings 1–3) are candidates for backlog entries.
- Every `/mcp` request reads the 1.4 MB spec and builds the tools, about 25 ms. A `tools/list` response is about 326 KB of JSON for 254 tools. Neither is cached; caching can come later if it matters.
- The internal request is a second pass through `Kernel::handle()`, so Telescope and Pulse record it as its own request, and the kernel's `requestStartedAt` is reset for the outer request.
- STANDARDS 2.9 still says "Tags become MCP toolsets". Toolsets are out of scope here and nothing groups tools by tag today; the sentence describes a possible future, so I left it.
- `PasskeyTest` "authenticates with a valid signature" failed once in the baseline run with "Failed to load EC public key" and passed on rerun. It is flaky on random EC keys and not related to this job.
- `vendor/` and `storage/` had to be set up in the worktree (`composer install`, storage directories); the agent environment doesn't provide them.

## Review fixes (after verdict NEEDS WORK)

- STANDARDS 10.2: removed the prose from the docblocks in `McpToolGenerator` (`outputSchema`, `objectProperties`, `convert`) and `McpDispatcher` (`request`, `fit`, `largest`). Only the generic `@param`/`@return` lines remain. The two real "why" notes (truncation keeps the shape; `$passes` must be monotonic) are now `//` comments.
- STANDARDS 10.1: removed the two "what" comments in `OperationTool`.
- STANDARDS 11.1: the two new `use` lines in `tests/Pest.php` are now in alphabetical order.
- `composer test` (0 failures) and `composer analyse` (no errors) pass again.
