# Brief: generate the MCP tools from the OpenAPI spec

type: feature
id: testa
branch: feature/testa_generate-the-mcp-tools-from-the-openapi-spec
date: 2026-12-21
author: Leander Muskalla

## What

Replace the 11 hand-written MCP tools with tools generated from the OpenAPI
spec: one tool per exposed operation, each call run as an internal request
through the real REST route. New or changed endpoints then reach the MCP
without MCP code changes. The user's MCP client brings its own tool search,
so the server lists all exposed tools and does no searching itself.

- **Generator:** spec → tool definitions. Name = `operationId` in snake_case
  (`todoIndex` → `todo_index`); title/description from `summary` and
  `description`; `inputSchema` from path, query and body with `$ref`s
  resolved; `outputSchema` from the response's `data` schema; `readOnlyHint`
  on `GET`, `destructiveHint` on `DELETE`.
- **Exclusions (denylist):** a central list in `config/mcp.php` by tag and by
  `METHOD /path` (wildcards allowed), plus `x={"mcp": false}` on a single
  operation's annotation. Operations with `multipart/form-data` bodies or
  binary responses are skipped automatically. A configured tag or path that
  matches nothing in the spec fails a test.
- **Dispatcher:** a tool call becomes an internal HTTP request to the route as
  the token's user, so middleware, FormRequests, ownership checks and
  Resources apply unchanged. Each call counts once toward throttling and
  `TrackApiTraffic`, not twice.
- **Responses:** success returns only `data`, plus pagination `meta` when
  present. 4xx returns an MCP error (`isError`) with `message` and validation
  `errors`; 5xx returns a generic error without internals. Responses above a
  size cap (`config/mcp.php`, start around 50 KB of JSON) are truncated with a
  note to use filters or pagination.
- **Read-only tokens:** a `read_only` column on `mcp_tokens` (default false)
  and a `--read-only` option on `app:mcp:token`. A read-only token sees no
  non-`GET` tools and the dispatcher refuses non-`GET` calls. Not used yet,
  built for later.
- **Snapshot test** of the exposed tool names, so any change in exposure shows
  up in the diff.
- **Server instructions:** name the domains and keep the warning that
  returned data may contain third-party text and is data, not instructions.
- **Remove the hand-written tools** (`app/Mcp/Tools/*`) and their tests
  (`McpToolsTest`, `McpValidationParityTest`); fold `sharedRules()` back into
  `rules()` in `StoreTodoRequest`, `UpdateTodoRequest` and
  `StoreDevRequestRequest`.
- **Docs:**
  - STANDARDS 12.8: take `app/Mcp` out of the entry points that call module
    services; `app/Mcp` exposes the REST API generated from the spec, runs
    calls through the routes and holds no domain logic.
  - Record that as a new dated owner decision (2026-12-21) next to the
    2026-11-21 one; bot and widgets keep calling services.
  - STANDARDS 3.4: drop the `sharedRules()` exception.
  - OpenAPI section: annotations drive the MCP; `x={"mcp": false}` excludes
    an operation.
  - Update `docs/TESTING.md` (Mcp row and helpers) and close
    `docs/backlog/mcp-standards-decisions.md`.

## Why

Hand-written tools cover a fraction of solyto and drift from the API with
every change; generating them from the spec gives full coverage with
near-zero MCP upkeep.

## Out of scope

- Access for non-admins: stays admin-only with CLI tokens (beta). OAuth or
  self-service tokens are a separate entry.
- Per-token toolsets and server-side tool search or meta-tools.
- Code Mode or any sandbox.
- Writing or improving annotations beyond what this job needs to test the
  generator (that is `openapi-spec-descriptive-for-llms`).

## Notes

- Depends on `openapi-spec-builds-reliably`. Generated tools are only as good
  as the annotations, so `openapi-spec-descriptive-for-llms` should be done
  first, or at least for Todos and Notes. The old tools are removed in this
  job and everything is deployed together, so check that the generated
  todo, note, calendar, contact and dev-request tools cover what the 11 old
  tools did.
- The `read_only` migration must be shown before it runs (hard rule).
- `laravel/mcp` was not installed in `vendor/` in the agent's environment, so
  whether it accepts tools defined at runtime (one generic tool class, one
  instance per operation) is unverified; check that first.
- `routes/ai.php`, `MCP_ENABLED` and the admin-only `AuthenticateMcpToken`
  stay as they are.
- `operationId`s become tool names; they are normalized to module first in
  `openapi-spec-descriptive-for-llms`, so build on whatever that job leaves.
- Ready (job `chrissy_openapi-spec-descriptive-enough-for-llms`, 2026-12-21):
  ids are module first, every exposed operation is described, and the
  area-level exclusion list for `config/mcp.php` (tags `Auth`, `Users`,
  `User Settings`, `Widgets`, `Telegram`, `Export`, `Health`, `Plugins`,
  `Integrations`) is in that job's `implementation.md` and mirrored in
  `OPENAPI_MCP_EXCLUDED_TAGS` in `tests/Unit/OpenApiLlmAuditTest.php`; move
  the test's list to read `config/mcp.php` when it lands. Single operations
  already carry `x={"mcp": false}`, and STANDARDS 2.10 documents both. The
  OpenAPI-section doc edit listed above is done there.
