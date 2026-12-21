## Summary

`php artisan l5-swagger:generate` now builds the spec (347 operations, no
warnings) and still works under `config:cache`. Tests now build the spec
through L5-Swagger and fail on a warning, a failed validation, a missing or
duplicate `operationId`, an operation without a route, or an `/api/v1` route
without an operation. The 19 routes that had no annotation are now documented.
`OpenApiSpecService` gives runtime code the spec and builds it on first use.

## Changes

TASK-1: The `Required @OA\Info() not found` error was not caused by the
environment. When `scanOptions.analyser` is null, L5-Swagger 10.1 always uses
an analyser that reads attributes only, so it never sees this project's
docblocks. An analyser object in `config/l5-swagger.php` fixes the build but
breaks `config:cache` (checked). Instead, the new
`app/OpenApi/DocBlockConfigFactory.php` extends L5-Swagger's `ConfigFactory`
and adds a docblock + attribute analyser. It is bound in
`app/Shared/Providers/AppServiceProvider.php`. I also corrected the analyser
comment in `config/l5-swagger.php`. This overrides a vendor class through the
container (one bind, one method), which the analyst flagged as worth a look.

TASK-2: Nothing to fix. Once TASK-1 was in, the build had no warnings,
unresolved `$ref`s or duplicate `operationId`s.

TASK-3: Rewrote `tests/Unit/OpenApiSpecTest.php`. It builds through
`GeneratorFactory` (the same path as the artisan command) into a temp dir,
once per process. It collects swagger-php's `trigger_error` warnings and
notices, runs `OpenApi::validate()` on the saved JSON, and checks that every
`operationId` is present and unique. I confirmed it fails on a deliberately
duplicated `operationId`. The existing operation → route test now uses this
built spec.

TASK-4: Added the route → operation test. It ignores `HEAD`, and ignores
`PATCH` when the same route also answers `PUT` (`apiResource` updates).
`OPENAPI_UNDOCUMENTED_ROUTES` is an exact-match exclusion list, so a stale
entry fails too.

TASK-5: Added operations for:
- `PasskeyController`: all 7 actions
- `AuthController`: forgot/reset password
- `UserController`: `update`, `changePassword`
- `CalendarController`: order, delete
- `ExportController`: store, status, download
- `LibraryPlantController`: `uploadCover`
- `ShortcutController`: `reorder`
- `health`: in `app/OpenApi/OpenApiSpec.php`

The only exclusion is the CORS preflight `OPTIONS
libraries/covers/{type}/{fileName}`. The existing `DELETE` docblocks for plants
and shortcuts sat above `uploadCover`/`reorder`, and a new docblock above them
orphaned them, so I moved each onto its `destroy()`.

TASK-6: Added `app/Shared/Services/OpenApiSpecService.php`. `path()` and
`spec()` read the configured `api-docs.json`. If the file is missing, it is
built into a sibling temp dir and then renamed into place, so readers never see
a half-written file. Test: `tests/Unit/OpenApiSpecServiceTest.php`.

TASK-7: Updated `docs/STANDARDS.md` §2 (the intro, 2.1 and 2.2; 2.5 now points
to the test instead of a grep) and the `OpenApiSpecTest` entry in
`docs/TESTING.md`.

TASK-8: `composer test` and `composer analyse` both exit 0.

## Known issues / follow-ups

- Deployment repo: run `php artisan l5-swagger:generate` (or delete
  `storage/api-docs/api-docs.json`) on deploy. If `storage/` persists across
  releases, the service otherwise keeps serving the previous release's spec.
  Building on first use takes about 5 s.
- Two concurrent first requests can both build the spec. The rename keeps the
  file consistent, but the work is duplicated. I didn't add a lock.
- Each spec build adds about 5.5 s to the test suite, and the suite now builds
  it twice (`OpenApiSpecTest` and `OpenApiSpecServiceTest`).
- In this worktree `composer install` failed at first because the
  `storage/framework/*` dirs and `.env` were missing. Both are gitignored and
  environmental. The missing `.env` causes the warnings in every test.
- Stricter OpenAPI 3.0 schema validation would need a new dependency. Not done.
