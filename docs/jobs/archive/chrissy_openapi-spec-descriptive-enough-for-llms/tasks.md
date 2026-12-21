# Tasks: OpenAPI spec descriptive enough for LLMs

id: chrissy
analyst: analyst
date: 2026-12-21

## Context found

- Branch checked: `feature/chrissy_openapi-spec-descriptive-enough-for-llms`, matching `brief.md`.
- The prerequisite job `vig` (`openapi-spec-builds-reliably…`) has landed.
  `tests/Unit/OpenApiSpecTest.php` builds the spec through L5-Swagger with
  `buildOpenApiSpec()` / `openApiOperations()`, and checks unique
  `operationId`s and route coverage. There are 347 operations.
- The MCP generator has **not** landed. `app/Mcp/` still holds the 11
  hand-written tools, and `config/mcp.php` has only `enabled` and
  `token_expiry_days`. That means `x={"mcp": false}` stays inert in this job,
  and the area-level exclusion list goes into this job's notes, not into
  `config/mcp.php` (per the brief).
- No code outside the annotations references an `operationId`. Only
  `OpenApiSpecTest` reads them, generically. Renaming them is spec-only.
- Tags in use today: Alerts, Auth, Calendars, **Calendar Attachments**,
  **Check-in / Check-In** (both in `CheckInController`), Clipboard,
  Contacts, Dashboard, Dev Requests, Export, Feeds, Finances, Friends, Goals,
  Health, Integrations, **Libraries - Books/Movies/Music/Games/Links/Quotes/
  Recipes/Plants/Covers**, Notes, Notifications (used by both
  `Users/NotificationController` and the `Notifications` module), Plugins,
  Shortcuts, Statistics, Tags, Telegram, Time Tracking, Todos, User Settings,
  Users, Weather, Widgets.
- These `operationId`s are not module-first: all of Libraries (`listLibraryBooks`,
  `storeLibraryMovie`, …, `musicIntegrations`), most of Calendars
  (`listCalendars`, `storeEvent`, `getEventTodoAttachments`,
  `startCalendarsImport`, …), Contacts (`listAddressBooks`, `storeContact`,
  `startContactsImport`, …), Feeds (`listFeedSubscriptions`, `testFeed`,
  `searchFeeds`, `listFriendFeeds`, …) and Finances (`listBudgets`,
  `storeWealthField`, …). Todos, Notes, TimeTracking, CheckIn, Tags, Goals,
  Alerts, DevRequests, Clipboard, Shortcuts, Users, Auth and Widgets already
  are.
- Query input is validated in `List*Request` classes (CheckIn, Feeds, Notes,
  Users, Widgets) and read directly in a few controllers (`FeedController`,
  `ShortcutController`, `ClipboardController`, `NoteCategoryController`,
  `ExportController`, `UserSettingsController`). Those are the places to
  look for un-annotated query filters.

## Decisions this task list takes (flag if wrong)

- **The audit is a Pest test, not an artisan command.** It sits next to
  `OpenApiSpecTest` and uses the same spec build. Gaps are pinned in a
  per-operation baseline constant that must match exactly, like
  `OPENAPI_KNOWN_DRIFT`. Each module task shrinks the baseline, so progress is
  measurable in the diff and gaps can't come back. The failure message lists
  the gaps, so no separate command is needed.
- **Drift between body and FormRequest gets a test** (TASK-4), not
  acceptance. Once the spec drives MCP tools, a silent mismatch shows up as
  a tool that can never succeed, and STANDARDS 2.6 already calls this
  check out as missing.
- **Operations MCP will exclude are exempt from the description audit.**
  Their tags and paths sit in one constant in the audit test that mirrors
  the future `config/mcp.php` list. Tag and `operationId` consistency still
  applies to them.

## Open questions (need an owner answer before the task that depends on it)

- **OQ-A: the Libraries tag(s).** The brief says "one tag per module", and
  Libraries is one module with nine `Libraries - X` tags and roughly 90
  operations. Collapsing them gives one toolset of about 90 tools. Keeping
  them gives nine toolsets and breaks the literal rule. TASK-3 makes all
  other tags consistent but leaves Libraries alone until this is answered.
  The Libraries tasks (TASK-12 to TASK-15) apply whichever answer comes.
- **OQ-B: the `Notifications` tag** covers in-app notifications
  (`Users/NotificationController`) and push/settings (`Notifications`
  module). Proposed: keep one `Notifications` tag and exclude push
  subscribe/unsubscribe/public-key from MCP. Confirm.
- **OQ-C: exposure of borderline areas.** Proposed **excluded**: `Auth`,
  `Users`, `User Settings`, `Widgets`, `Telegram`, `Export`, `Health`,
  `Plugins` (AI-provider and plugin config), `Integrations`, and the
  connect/import flows that take third-party credentials or URLs
  (`ExternalCalendar*` account store/update/connect, calendar/contact/feed
  `import*` start/select). Proposed **exposed**: `Friends` read-only
  (`friendListFriends`; requests excluded), `Dashboard` quick-add, `Weather`,
  `Statistics`. TASK-2 records this list. A human should confirm it before
  the generator job uses it.

## Task breakdown

TASK-1: Add an LLM-readiness audit test that reports, per exposed operation, a missing `description`, path/query params without a `description`, a JSON request body without a schema, a 2xx JSON response without a `data` schema, a missing or multiple tag, and an `operationId` whose prefix doesn't match its tag's resource nouns. The current gaps are pinned as an exact-match baseline.
  files: tests/Unit/OpenApiLlmAuditTest.php (new), tests/Pest.php (move `buildOpenApiSpec()`/`openApiOperations()` here so both tests share them), tests/Unit/OpenApiSpecTest.php (drop the moved helpers), docs/TESTING.md (OpenAPI row)
  depends: none
  risk: medium — moving the static-cached spec build into `Pest.php` must still build once per process and keep `OpenApiSpecTest` green, and the baseline will be large (hundreds of entries) at first.

TASK-2: Add the MCP exclusion list to the audit test (tags plus `METHOD /path` patterns, per OQ-C), make the audit skip those operations, and add a check that every listed tag/path matches at least one operation. Copy the same list, with reasons, into this job's `implementation.md` under "For the MCP generator".
  files: tests/Unit/OpenApiLlmAuditTest.php, docs/jobs/chrissy_openapi-spec-descriptive-enough-for-llms/implementation.md
  depends: TASK-1
  risk: low — test-only. The list itself is a product decision (OQ-C) and is easy to change later.

TASK-3: Make the tags consistent: `Check-In` → `Check-in` (`CheckInController`) and `Calendar Attachments` → `Calendars` (`EventAttachmentController`). Add a top-level `@OA\Tag` with a one-line description for every module tag in `OpenApiSpec.php`, and an audit check that every operation tag is declared there. Libraries tags wait for OQ-A.
  files: app/Api/CheckIn/Controllers/CheckInController.php, app/Api/Calendars/Controllers/EventAttachmentController.php, app/OpenApi/OpenApiSpec.php, tests/Unit/OpenApiLlmAuditTest.php
  depends: TASK-1
  risk: low — tag strings only. Swagger UI grouping changes, nothing else.

TASK-4: Add a test that compares each JSON `@OA\RequestBody` with the `rules()` of the FormRequest type-hinted on the route's controller action. The top-level property names must match the top-level rule keys, and the body's `required` list must match the keys with a `required` rule. The test has an exact-match allow-list for known drift, starting with whatever it finds today.
  files: tests/Unit/OpenApiRequestBodyDriftTest.php (new), tests/Pest.php (shared helpers if needed), docs/TESTING.md
  depends: TASK-1
  risk: medium — some `rules()` read `$this->route()`/`$this->user()` or build rules conditionally, so instantiating them outside a request needs care. Those go on the allow-list with a reason; the test doesn't stub around them.

TASK-5: Todos: normalize ids if needed. Give every operation in Todos (todos, subtasks, categories, workspaces) a `summary`, a 1–2 sentence `description` (`todoIndex` vs `todoListDueDate` stated explicitly), described params with id provenance ("a todo id from `todoIndex`"), and body fields with descriptions, enums, formats, ranges and defaults that match the FormRequests. Response `data` schemas must match the Resources. Remove the fixed entries from both baselines.
  files: app/Api/Todos/Controllers/TodoController.php, TodoCategoryController.php, TodoWorkspaceController.php, app/Api/Todos/Resources/* (schema descriptions), tests/Unit/OpenApiLlmAuditTest.php, tests/Unit/OpenApiRequestBodyDriftTest.php
  depends: TASK-1, TASK-4
  risk: low — annotation-only, but read `StoreTodoRequest`/`UpdateTodoRequest` and `TodoService::list*` closely so the descriptions are true (e.g. which todos `index` leaves out).

TASK-6: Notes: same treatment as TASK-5 for notes, note categories and note import. Spell out `noteIndex`/`noteHidden`/`noteNewest`/`noteRecent`, journal marks, backlinks, and the hidden-category opt-in. Mark `noteImport` (upload) only if the generator wouldn't skip it automatically.
  files: app/Api/Notes/Controllers/NoteController.php, NoteCategoryController.php, NotesImportExportController.php, app/Api/Notes/Resources/*, app/Api/Notes/Requests/ListJournalMarksRequest.php (read only), both test baselines
  depends: TASK-1, TASK-4
  risk: low — annotation-only. The four similar list endpoints are where a wrong description would mislead.

TASK-7: Calendars: rename `operationId`s module-first (`listCalendars` → `calendarIndex`, `storeEvent` → `calendarEventStore`, `getEventTodoAttachments` → `calendarEventTodoAttachmentIndex`, `startCalendarsImport` → `calendarImportStart`, …), then enrich the calendar, event, occurrence, sharing and invite operations as in TASK-5. That includes the date-range/query params on `listEvents`/`listWidgetEvents` and the recurring-occurrence semantics.
  files: app/Api/Calendars/Controllers/CalendarController.php, EventAttachmentController.php, ExternalCalendarController.php, ImportController.php, app/Api/Calendars/Resources/*, app/Api/Calendars/Requests/* (read only), both test baselines
  depends: TASK-1, TASK-3, TASK-4
  risk: medium — the largest controller (19 ops), with occurrence/series behaviour that is easy to describe wrongly. Annotations only; DAV routes and the `pgsql` connection stay untouched.

TASK-8: Contacts: rename module-first (`listAddressBooks` → `contactAddressBookIndex`, `storeContact` → `contactStore`, `startContactsImport` → `contactImportStart`, …) and enrich address book and contact operations as in TASK-5. Photo upload/binary ops are left to auto-skip.
  files: app/Api/Contacts/Controllers/ContactController.php, ImportController.php, app/Api/Contacts/Resources/*, both test baselines
  depends: TASK-1, TASK-4
  risk: low — annotation-only.

TASK-9: Feeds: rename module-first (`listFeedSubscriptions` → `feedSubscriptionIndex`, `listFeedItems` → `feedItemIndex`, `listFriendFeeds` → `feedFriendIndex`, `testFeed` → `feedTest`, `searchFeeds` → `feedSearch`, …) and enrich as in TASK-5. That includes the `ListFeedItemsRequest` filters/pagination and the query params `FeedController` reads directly.
  files: app/Api/Feeds/Controllers/FeedController.php, FeedImportController.php, app/Api/Feeds/Resources/*, app/Api/Feeds/Requests/ListFeedItemsRequest.php (read only), both test baselines
  depends: TASK-1, TASK-4
  risk: low — annotation-only. Pagination meta needs to show up in the response schema.

TASK-10: Finances: rename module-first (`listBudgets` → `budgetIndex`, `listBudgetValues` → `budgetValueIndex`, `storeWealthField` → `wealthFieldStore`, `updateWealthFieldValue`/`updateWealthValue` → distinct `wealth…` names, …) and enrich budgets, budget values and wealth as in TASK-5.
  files: app/Api/Finances/Controllers/BudgetController.php, WealthController.php, app/Api/Finances/Resources/*, both test baselines
  depends: TASK-1, TASK-4
  risk: medium — `updateWealthFieldValue` and `updateWealthValue` look alike. If their difference can't be described honestly, that goes to a backlog entry (TASK-22), not into a guess.

TASK-11: Time Tracking and Check-in: enrich entries (start/stop vs store, statistics range params), projects, categories, check-ins, check-in values/marks and trackers as in TASK-5. Ids are already module-first.
  files: app/Api/TimeTracking/Controllers/*.php, app/Api/CheckIn/Controllers/*.php, their Resources, app/Api/CheckIn/Requests/List*.php (read only), both test baselines
  depends: TASK-1, TASK-3, TASK-4
  risk: low — annotation-only.

TASK-12: Libraries, Books and book genres: rename module-first (`listLibraryBooks` → `libraryBookIndex`, `recommendLibraryBook` → `libraryBookRecommend`, …), apply the OQ-A tag decision, and enrich as in TASK-5. External search/import ops say which provider they hit and that they create nothing (search) or create an entry (import).
  files: app/Api/Libraries/Controllers/LibraryBookController.php, LibraryBookGenreController.php, related Resources, both test baselines
  depends: TASK-1, TASK-4, OQ-A
  risk: low — annotation-only.

TASK-13: Libraries, Movies and Music (plus their genres and `musicIntegrations` → `libraryMusicIntegrationIndex`): same as TASK-12.
  files: app/Api/Libraries/Controllers/LibraryMovieController.php, LibraryMovieGenreController.php, LibraryMusicController.php, LibraryMusicGenreController.php, related Resources, both test baselines
  depends: TASK-1, TASK-4, OQ-A
  risk: low — annotation-only.

TASK-14: Libraries, Games (plus genres), Links (plus categories) and Quotes: same as TASK-12.
  files: app/Api/Libraries/Controllers/LibraryGameController.php, LibraryGameGenreController.php, LibraryLinkController.php, LibraryLinkCategoryController.php, LibraryQuoteController.php, related Resources, both test baselines
  depends: TASK-1, TASK-4, OQ-A
  risk: low — annotation-only.

TASK-15: Libraries, Recipes, Plants and Covers: same as TASK-12. The plant cover upload and `showLibraryCover` (binary) are left to auto-skip.
  files: app/Api/Libraries/Controllers/LibraryRecipeController.php, LibraryPlantController.php, LibraryCoverController.php, related Resources, both test baselines
  depends: TASK-1, TASK-4, OQ-A
  risk: low — annotation-only.

TASK-16: Small exposed modules (Tags, Goals, Alerts, Dev Requests, Clipboard, Shortcuts): enrich as in TASK-5. Tags must state that tags are shared across modules; Alerts must explain suggestions vs alerts.
  files: app/Api/{Tags,Goals,Alerts,DevRequests,Clipboard,Shortcuts}/Controllers/*.php, their Resources, both test baselines
  depends: TASK-1, TASK-4
  risk: low — annotation-only.

TASK-17: Dashboard, Weather, Statistics, Friends and the in-app Notifications list: enrich whatever OQ-C/OQ-B leave exposed, as in TASK-5. Quick-add `detect` vs `commit` is the likely mix-up and needs spelling out.
  files: app/Api/Dashboard/Controllers/QuickAddController.php, app/Api/Weather/Controllers/WeatherController.php, app/Api/Statistics/Controllers/StatisticsController.php, app/Api/Users/Controllers/FriendController.php, app/Api/Users/Controllers/NotificationController.php, related Resources, both test baselines
  depends: TASK-1, TASK-2, TASK-4, OQ-B, OQ-C
  risk: low — annotation-only.

TASK-18: Add `x={"mcp": false}` to the single operations that OQ-C excludes inside exposed modules (e.g. external-calendar account store/update/connect, import start/select, push subscribe/unsubscribe/public-key, friend request ops). Add an audit check that every `x-mcp` value is the boolean `false`.
  files: affected controllers in Calendars, Contacts, Feeds, Notifications, Users; tests/Unit/OpenApiLlmAuditTest.php
  depends: TASK-2, the TASK-7/8/9 renames (to avoid conflicting edits), OQ-C
  risk: low — inert until the generator lands. First check that swagger-php serializes `x={"mcp": false}` as `x-mcp: false` without a validation warning.

TASK-19: Normalize the remaining non-module-first ids in excluded areas only where they break the rule (`aiProviderIndex` in Plugins → `pluginAiProviderIndex` or similar), and make the audit's id-prefix check apply to all operations, excluded ones too.
  files: app/Plugins/Controllers/UserPluginController.php, tests/Unit/OpenApiLlmAuditTest.php
  depends: TASK-1, TASK-7 to TASK-15
  risk: low — spec-only rename.

TASK-20: Once every exposed module is done, assert that the audit baseline is empty and remove the constant (or keep it empty, like `OPENAPI_KNOWN_DRIFT`).
  files: tests/Unit/OpenApiLlmAuditTest.php
  depends: TASK-5 to TASK-17
  risk: low — test-only.

TASK-21: Extend STANDARDS §2 with the rules this job settles on. §2.5 becomes "module-first `<module><Resource><Action>`, stable once released, the MCP tool name". New rules cover: operation `summary` + 1–2 sentence `description` written for a model (what it does, when to use it, what it does not do); every param/body field described, with enums/formats/ranges/defaults and id provenance; query filters/pagination annotated; one declared tag per module; `x={"mcp": false}` and the exclusion list; the audit and body-drift checks. Update §2.6, whose "`rules()` vs `@OA\RequestBody` has no check" is now false. Add a dated Decision for the audit and drift-test choice.
  files: docs/STANDARDS.md, docs/TESTING.md
  depends: TASK-1, TASK-2, TASK-4, TASK-18
  risk: low — docs only, but it must not contradict the MCP generator backlog entry's planned OpenAPI-section edits.

TASK-22: Add a separate `docs/backlog/` entry for each endpoint whose annotation couldn't be written honestly because the behaviour is confusing (collected during TASK-5 to TASK-17). Also add a note to `docs/backlog/generate-mcp-tools-from-openapi-spec.md` that the exclusion list in this job's `implementation.md` is ready to pick up.
  files: docs/backlog/*.md (new entries), docs/backlog/generate-mcp-tools-from-openapi-spec.md
  depends: TASK-5 to TASK-17
  risk: low — docs only. Endpoint behaviour must not change here.

TASK-23: Run `composer test` and `composer analyse` and get both to exit 0. Regenerate the spec once (`php artisan l5-swagger:generate` into a temp dir via the test) to confirm there are no warnings and that `operationId`s are still unique after the renames.
  files: none (verification)
  depends: all
  risk: low — but the renames touch ~150 ids, so a duplicate or typo would show up here.

## Suggested order

TASK-1 → TASK-2, TASK-3, TASK-4 → TASK-5, TASK-6 (Todos and Notes first, so the
generator can be tried on them) → TASK-7 … TASK-17 in any order, each its own
commit → TASK-18, TASK-19 → TASK-20 → TASK-21, TASK-22 → TASK-23.
TASK-12 to TASK-15 wait for OQ-A, and TASK-17/TASK-18 wait for OQ-B/OQ-C.
