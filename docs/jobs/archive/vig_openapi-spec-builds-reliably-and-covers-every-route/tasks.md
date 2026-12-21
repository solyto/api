# Tasks: OpenAPI spec builds reliably and covers every route

id: vig
analyst: analyst
date: 2026-12-21

## Findings (read before starting)

- **Root cause of `Required @OA\Info() not found`** (likely not environmental):
  L5-Swagger 10.1.0 `Generator::setAnalyser()` uses
  `scanOptions.analyser` if set, otherwise **hard-codes**
  `new ReflectionAnalyser([new AttributeAnnotationFactory()])` — attributes
  only. This project uses docblock `@OA` annotations exclusively, and
  `config/l5-swagger.php` has `'analyser' => null`, so `l5-swagger:generate`
  sees no annotations at all. `tests/Unit/OpenApiSpecTest.php` passes because
  it calls `OpenApi\Generator` directly (swagger-php's own default analyser
  includes the docblock factory when `doctrine/annotations` is installed),
  i.e. the test does not exercise the real build path.
  Source: https://raw.githubusercontent.com/DarkaOnLine/L5-Swagger/10.1.0/src/Generator.php
- `vendor/` is not present in this worktree; run `composer install` first
  (brief note). Confirm the root cause against
  `vendor/darkaonline/l5-swagger/src/Generator.php` before fixing.
- Existing coverage is one direction only: `OpenApiSpecTest` checks every
  documented operation has a route (`OPENAPI_KNOWN_DRIFT`, must stay empty,
  STANDARDS 2.2). Nothing checks route → operation, `operationId`
  uniqueness (STANDARDS 2.5 has only a grep check), or spec validity.
- Known unannotated `/api/v1` routes from reading `routes/api.php`:
  `GET health`, all 7 `PasskeyController` routes (`auth/passkey/authenticate-options`,
  `auth/passkey/authenticate`, `auth/passkeys/register-options`,
  `auth/passkeys/register`, `GET/PUT/DELETE auth/passkeys[/{passkey}]` — the
  controller has no `@OA` at all), and `OPTIONS libraries/covers/{type}/{fileName}`.
  The brief's ~20 missing is a spot count; the coverage test (TASK-4) produces
  the exact list.
- Laravel adds `HEAD` to every `GET` route; the coverage test must ignore it.
  `apiResource('/')` with `->parameters([''=>'x'])` produces URIs like
  `api/v1/todos/{todo}` — check the real URIs via the route table, not by
  reading `routes/api.php`.
- No JSON-Schema/OpenAPI validator package is in `composer.lock`. Adding one
  needs human approval (policy). Use swagger-php's own validation
  (`OpenApi::validate()` + treating logged warnings/errors as failures) unless
  a human approves a dependency.
- Deploys run from the separate `solyto/deployment` repo, and `storage/**` is
  gitignored, so a deploy-time build step cannot be added from here.

## Task breakdown

TASK-1: Make `php artisan l5-swagger:generate` scan docblock annotations by configuring the analyser to use `DocBlockAnnotationFactory` (plus `AttributeAnnotationFactory`), then confirm the command succeeds with zero warnings.
  files: config/l5-swagger.php
  depends: none (run `composer install` first)
  risk: medium — putting an object into config breaks `php artisan config:cache` (var_export of objects without `__set_state`); verify `config:cache` still works, and if not, configure the analyser elsewhere (e.g. bind it in a service provider or a small L5Swagger generator override) rather than in the config array.

TASK-2: Fix any annotation errors/warnings the now-working `l5-swagger:generate` surfaces (duplicate operationIds, unresolved `$ref`s, invalid annotation syntax) until it builds cleanly.
  files: app/Api/*/Controllers/*.php, app/Api/*/Resources/*.php, app/Plugins/Controllers/UserPluginController.php, app/OpenApi/OpenApiSpec.php (exact set unknown until TASK-1 runs)
  depends: TASK-1
  risk: medium — scope is unknown until the build runs; keep changes to what is needed to build validly (no description/schema improvements — out of scope). If this turns out to be large, report it rather than expanding.

TASK-3: Add a test that builds the spec through L5-Swagger's real generator (same config as the artisan command, not a direct `OpenApi\Generator`), fails on any swagger-php warning/error or failed `validate()`, and asserts every `operationId` is present and unique.
  files: tests/Unit/OpenApiSpecTest.php (or a new tests/Unit/OpenApiSpecBuildTest.php)
  depends: TASK-1, TASK-2
  risk: medium — the generator writes to `storage/api-docs`; the test must write to a temp dir (override `l5-swagger.defaults.paths.docs`) and clean up, so it does not clobber a runtime copy or leak between tests.

TASK-4: Add a route → operation coverage test: every route whose URI starts with `api/v1` must have a matching operation (method + path, ignoring `HEAD`), with an explicit, documented exclusion list for routes that should stay undocumented; switch the existing operation → route test to use the same built spec as TASK-3.
  files: tests/Unit/OpenApiSpecTest.php
  depends: TASK-3
  risk: low — test-only; the exclusion list must be exact (fail on stale entries, as `OPENAPI_KNOWN_DRIFT` does).

TASK-5: Add `@OA` operations for the `/api/v1` routes TASK-4 reports as missing (at least `PasskeyController`'s 7 actions and `health`), following STANDARDS §2 (relative paths, envelope refs, `ValidationErrorResponse` for 422, unique `<resource><Action>` operationIds); decide per route whether it belongs in the exclusion list instead (e.g. the CORS `OPTIONS libraries/covers/...` route).
  files: app/Api/Users/Controllers/PasskeyController.php, app/OpenApi/ (`health` is a route closure, so its annotation lives here — routes/api.php does not change), plus whatever other controllers TASK-4 flags
  depends: TASK-4
  risk: medium — passkey endpoints have WebAuthn-shaped request/response bodies; document them accurately from the FormRequests/controller code, not by guessing. Keep each operation minimal (detail is `openapi-spec-descriptive-for-llms`).

TASK-6: Make the generated spec available at runtime: provide one place that returns the spec JSON path/content, generating it via L5-Swagger on first use when `storage/api-docs/api-docs.json` is missing (deploy lives in another repo, so cache-on-first-use is the self-contained option), with a test.
  files: new class under app/Shared/Services/ (e.g. OpenApiSpecService.php), a test under tests/Unit or tests/Feature
  depends: TASK-1
  risk: medium — concurrent first requests could race on the file write (write to a temp file and rename atomically); a stale spec after deploy is possible if `storage/` persists across releases — document that the deploy should run `l5-swagger:generate` or delete the file, and flag it as a follow-up for the deployment repo. Must not touch `app/Mcp/`.

TASK-7: Update STANDARDS §2 intro/2.2/2.5 to describe the new checks (route → operation coverage + exclusion list, operationId uniqueness enforced by test, spec built via L5-Swagger) and the current operation count.
  files: docs/STANDARDS.md
  depends: TASK-4, TASK-5
  risk: low — docs only; follow docs/STANDARDS_WORKFLOW.md for how standards are edited.

TASK-8: Run `composer test` and `composer analyse` and get both to exit 0.
  files: none expected (fixes go back to the task that caused them)
  depends: TASK-1 … TASK-7
  risk: low — verification gate required by the project.

## Open points (not blocking, for the developer/reviewer)

- If `config:cache` cannot hold the analyser object (TASK-1), the developer picks the alternative; no human decision needed unless it means overriding L5-Swagger classes in a way that feels like a new abstraction — then flag it.
- A stricter OpenAPI 3.0 schema validation would need a new dependency; not done without human approval.
- Deploy-repo follow-up: run `php artisan l5-swagger:generate` at deploy (TASK-6 notes).
