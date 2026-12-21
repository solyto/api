# Verdict: OpenAPI spec builds reliably and covers every route

id: vig
reviewer: reviewer
date: 2026-12-21

## Review

Verified on `feature/vig_openapi-spec-builds-reliably-and-covers-every-route`
against `main...HEAD`. `composer test` exits 0 (all pass; the warnings come from
the missing `.env` in this environment). `composer analyse` exits 0.
`php artisan l5-swagger:generate` exits 0 and writes 347 operations.

TASK-1: PASS
notes: The root cause is confirmed in `vendor/darkaonline/l5-swagger/src/Generator.php:245-248`:
with a null analyser, L5-Swagger uses its attributes-only default.
`app/OpenApi/DocBlockConfigFactory.php` sets a docblock + attribute analyser only
when none is configured (`??=`), and `AppServiceProvider` binds it. The config file
keeps `null`, so `config:cache` is not affected. This is one small subclass
through the container, which the analyst's open point allowed.

TASK-2: PASS
notes: The build gives no warnings, so no annotation fixes were needed.

TASK-3: PASS
notes: `tests/Unit/OpenApiSpecTest.php` builds through `GeneratorFactory` into a
temp dir and cleans up afterwards. It catches swagger-php `trigger_error` output
(the `DefaultLogger` path, since L5-Swagger passes no logger), runs
`OpenApi::validate()`, and checks that every `operationId` is present and unique.

TASK-4: PASS
notes: The route → operation test ignores `HEAD`, and ignores `PATCH` when the
route also answers `PUT`. `OPENAPI_UNDOCUMENTED_ROUTES` is compared exactly, so a
stale entry fails. The operation → route test now uses the same built spec.

TASK-5: PASS
notes: 19 operations were added. The passkey annotations match the routes
(`routes/api.php:93-111`), the FormRequests and the inline `validate()`.
The orphaned `DELETE` docblocks for plants and shortcuts now sit on `destroy()`.
In `ShortcutController`, `reorder()` was moved above the `Delete` block and its
body is unchanged. The only exclusion is the CORS `OPTIONS` route.

TASK-6: PASS
notes: `app/Shared/Services/OpenApiSpecService.php` builds the spec into a sibling
temp dir and renames it into place, and puts the config back in `finally`.
`tests/Unit/OpenApiSpecServiceTest.php` covers both cases: building on first use
and serving an existing file. The deploy-repo follow-up is written down in
`implementation.md`.

TASK-7: PASS
notes: STANDARDS §2 intro, 2.1, 2.2 and 2.5 and `docs/TESTING.md` now describe
the new checks. Nothing in `docs/policies/` or `docs/AGENTS.md` was touched.

TASK-8: PASS
notes: Both commands exit 0, as re-run by the reviewer.

## Security

None. No secrets and no new dependencies. `app/Mcp/`, `pgsql` and the DAV
routes are untouched.

## Overall

APPROVED

Nothing blocks the merge.
