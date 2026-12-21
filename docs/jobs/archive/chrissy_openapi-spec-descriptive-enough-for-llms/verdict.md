# Verdict: OpenAPI spec descriptive enough for LLMs

id: chrissy
reviewer: reviewer
date: 2026-12-21

## Review

Reviewed `git diff main...HEAD` (84 files). Every change under `app/` is a
docblock/annotation line (no executable code changed), so endpoint behaviour is
untouched as the brief requires. `composer test` exits 0 (2509 tests; the
per-test warnings come from the container's `.env.testing` mount, not from
this change) and `composer analyse` exits 0 ("No errors"). STANDARDS §2.1/2.3/2.4
grep checks give 0. Spot-checked annotations against the code: `todoIndex` vs
`todoListDueDate` (5-minute completed window, 30-day due range), the
`StoreTodoRequest` rules and defaults, the `tagUpdate` `title`→`name` fix
against `UpdateTagRequest`, and the `wealthValueStore`/`wealthValueUpdate`
split. All of them match.

TASK-1: PASS
notes: `tests/Unit/OpenApiLlmAuditTest.php` checks every gap category the brief lists. The helpers moved to `tests/Pest.php` with a static cache. `docs/TESTING.md` is updated.

TASK-2: PASS
notes: `OPENAPI_MCP_EXCLUDED_TAGS`/`_PATHS` have a matched-entry check. The list is recorded in implementation.md ("For the MCP generator") and follows OQ-C.

TASK-3: PASS
notes: `Check-In`→`Check-in` and `Calendar Attachments`→`Calendars`. All tags are declared with descriptions in `OpenApiSpec.php`, and the audit checks this.

TASK-4: PASS
notes: `tests/Unit/OpenApiRequestBodyDriftTest.php`. Every allow-list entry has a reason.

TASK-5 – TASK-11: PASS
notes: Ids are module-first and descriptions carry provenance. The data schemas are covered by the empty audit baseline.

TASK-12 – TASK-15: PASS
notes: Per-type Libraries tags are kept (OQ-A). `libraryMusicIndex` gives the tool name `library_music_index`, which matches the owner's "something like libraries_music_index".

TASK-16, TASK-17: PASS

TASK-18: PASS
notes: 16 operations carry `x={"mcp": false}`, and the audit enforces that the value is only `false`.

TASK-19: PASS

TASK-20: PASS
notes: `OPENAPI_LLM_GAPS` is empty. There is a new check that operationIds referenced in descriptions exist.

TASK-21: PASS
notes: STANDARDS §2 intro, 2.5 and 2.6 are updated. Rules 2.7–2.10 and a dated Decision are added.

TASK-22: PASS
notes: The backlog entries exist in `docs/backlog/` (a gitignored hub mount, so they are not in the branch diff). The "Ready" note is in `generate-mcp-tools-from-openapi-spec.md`.

TASK-23: PASS
notes: Verified independently. Both commands exit 0.

## Security

None. The change touches annotations, tests and docs only. No secrets are in the diff.

## Overall

APPROVED

No blockers.
