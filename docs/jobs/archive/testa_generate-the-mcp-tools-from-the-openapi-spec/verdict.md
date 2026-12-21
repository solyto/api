# Verdict: generate the MCP tools from the OpenAPI spec

id: testa
reviewer: reviewer agent
date: 2026-12-21

## Review

Branch `feature/testa_generate-the-mcp-tools-from-the-openapi-spec`, diff `main...HEAD`.
The reviewer ran the full suite in the worktree: `composer test` exited 0 (0 failures; the warnings are the missing `.env`). `composer analyse` reported `[OK] No errors`.

The design does what the brief asks, and the tests cover it: runtime tools, the dispatcher through the HTTP kernel, traffic counted once, named limiters kept, read-only tokens, the 4xx/5xx mapping, truncation, the snapshot, and the docs. The only blockers are standards violations in the new code.

TASK-1: PASS
notes: Findings are recorded in implementation.md. Only `vendor/` was installed; no package was added.

TASK-2: PASS
notes: `config/mcp.php` has `excluded_tags`, `excluded_paths` and `max_response_bytes`. `OpenApiLlmAuditTest` reads the config, and its "matches every MCP exclusion" test covers it.

TASK-3: PASS
notes: The migration is additive and was shown in implementation.md without being run. The fillable, cast, service, `--read-only` option and request attribute are all in place. The auth and admin checks in `AuthenticateMcpToken` are unchanged.

TASK-4: PASS (fixed in 3ab277f; original notes below)
notes: The logic is correct and tested, and the audit uses the generator's own `isExcluded`/`isSkipped`. Two problems:
- **STANDARDS 10.2:** prose docblocks. Docblocks are only for `@OA`, `@mixin`, relation generics, `@throws` and array-generic shapes; `tests/TestCase.php` is "the one file with prose docblocks".
  - `app/Mcp/Services/McpToolGenerator.php:153` ("The tool result is the envelope's `data`…")
  - `:176` ("The properties and required names…")
  - `:201-202` ("OpenAPI 3.0 schema → JSON Schema…")
- **STANDARDS 10.2:** `app/Mcp/Services/McpDispatcher.php:55`, `:168-169` and `:209` have the same prose-docblock problem (they come from TASK-6/7 but are listed here together). Turn the "why" parts into `//` comments or drop them, and keep only the `@param`/`@return` generic lines.

TASK-5: PASS (fixed in 3ab277f; original notes below)
notes: Functionally correct (`SolytoServer::boot()`, one page, `shouldRegister`, instructions). Two comments break STANDARDS 10.1 ("a comment says why, never what"):
- `app/Mcp/Tools/OperationTool.php:13` ("One instance per exposed OpenAPI operation, built by McpToolGenerator.") is a class summary.
- `app/Mcp/Tools/OperationTool.php:41` ("A read-only token does not see the tools that write.") restates `shouldRegister()`.

TASK-6: PASS (code); see the TASK-4 notes for the docblocks in `McpDispatcher.php`
notes:
- Path values are `rawurlencode`d, and unknown arguments are dropped.
- The outer request, facade, default guard and sanctum user are restored in `finally`.
- The `TrackApiTraffic` skip uses a request attribute, which a client cannot set.
- The `X-Client-Version` choice is flagged and tested.

TASK-7: PASS
notes: 2xx returns `data` and `meta` only. 4xx returns `message` and `errors`. 5xx and non-JSON bodies return a generic error. Truncation keeps the shape, and each branch has a test.

TASK-8: PASS
notes: The 11 tools, `SolytoTool` and both test files are gone. `sharedRules()` is inlined with the same rules.

TASK-9: PASS (fixed in 3ab277f; original notes below)
notes: The snapshot and the end-to-end tests are fine. **STANDARDS 11.1** ("match the file you are in"): `tests/Pest.php` keeps its `use` lines alphabetical, but lines 10-11 insert `App\Mcp\Services\McpTokenService` and `App\Shared\Services\OpenApiSpecService` between `App\Dav\DTOs\CalendarDTO` and `App\Dav\Factories\DavServerFactory`. Move them to their sorted places.

TASK-10: PASS
notes: The coverage gaps (search, the upcoming-events range, dev request with comments, privacy, hidden notes) are reported for the owner, not built, as the task says. The two open owner decisions (hidden notes, the `devRequestStore` privacy sentence) are product calls, not blockers for this review.

TASK-11: PASS
notes: STANDARDS 2 intro, 2.10, 3.4, 12.1, 12.8 and Decisions (new 2026-12-21 entry, amended 2026-11-21 entry) are updated, as are TESTING.md and the backlog entry. `docs/backlog/mcp-standards-decisions.md` is no longer present.

## Security

Not run separately. Findings from this review:
- 5xx responses don't leak internals (tested).
- A path argument can't leave its route (tested).
- The `Authorization` header isn't forwarded to the internal request.
- Read-only refusal is enforced twice: at listing and in the dispatcher.
None of these is a blocker.

## Re-review (attempt 2)

Commit `3ab277f` fixes all three blockers:
- The prose in the docblocks of `McpToolGenerator` and `McpDispatcher` is gone. The two real "why" notes are now `//` comments.
- The two "what" comments in `OperationTool` are gone.
- The `use` lines in `tests/Pest.php` are in alphabetical order.

I checked the rest of the `main...HEAD` diff under `app/`, `config/`, `database/`, `routes/` and `tests/` and found no other prose docblocks. The remaining comments explain why, not what. The fix commit changes no behaviour.

I ran the full suite again in the worktree. `composer test` exited 0 (2453 warnings from the missing `.env`, 0 failures). `composer analyse` reported `[OK] No errors`.

## Overall

APPROVED

No blockers remain.
