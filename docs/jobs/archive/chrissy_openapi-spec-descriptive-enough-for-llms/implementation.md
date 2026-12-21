# Implementation: OpenAPI spec descriptive enough for LLMs

id: chrissy
developer: developer
date: 2026-12-21

## Summary

The OpenAPI annotations now carry enough text for a model to pick and call an
operation: every operation the MCP generator will expose has a `summary`, a
`description` written for a model (what it does, when to use it, what it does
not do), described parameters and body fields with id provenance, and a
`data` schema. `operationId`s are module first. Tags are one per module and
declared. The operations MCP must not expose are marked. Two new tests keep it
that way: an LLM-readiness audit with an empty baseline, and a request-body
drift test against the FormRequests. `composer test` and `composer analyse`
both exit 0.

## Changes

TASK-1: `tests/Unit/OpenApiLlmAuditTest.php` (new). It reports per
operationId a missing summary/description, undescribed params and body
fields, a JSON body without a schema, a 2xx JSON response without `data` (the
bare `SuccessResponse` counts as `data: null`), not exactly one tag, and an
id that does not start with its tag's prefix (`OPENAPI_TAG_ID_PREFIXES`).
The spec build helpers moved from `OpenApiSpecTest` to `tests/Pest.php` (still
built once per process). `docs/TESTING.md` updated.

TASK-2: MCP exclusion list in the audit (`OPENAPI_MCP_EXCLUDED_TAGS`,
`OPENAPI_MCP_EXCLUDED_PATHS`), with a check that every entry matches an
operation. Excluded operations skip the description checks but not the
tag/id checks. Uploads and binary responses are skipped too.

TASK-3: `Check-In` → `Check-in`, `Calendar Attachments` → `Calendars`. Every
tag is declared with a description in `app/OpenApi/OpenApiSpec.php`, and the
audit checks that. Libraries keep one tag per library type (OQ-A).

TASK-4: `tests/Unit/OpenApiRequestBodyDriftTest.php` (new). It compares each
JSON request body (for a GET, the query parameters) with the `rules()` of the
FormRequest on the route's action: top-level keys and the `required` list.
`required`/`present` count, `sometimes|required` does not, and `confirmed`
adds `<key>_confirmation`. `rules()` runs with an authenticated user. Known
drift is in `OPENAPI_REQUEST_DRIFT`, each entry with a reason (22 left:
inline validation, two `rules()` that need the route, offset/limit read
outside the FormRequest, and two deliberate `required` differences).

TASK-5: Todos (todos, subtasks, categories, workspaces). `todoIndex` and
`todoListDueDate` are told apart. Title shortcut parsing on create is
documented. Tags are replaced on update. Deletes say what they take along.
`Todo.id` is fixed to uuid.

TASK-6: Notes. The four list endpoints are told apart (visible/hidden,
newest/recent, tags or not). The journal, backlinks and hidden-category
behaviour are documented, and so is the fact that deleting a category deletes
its notes. Content is HTML. `Note.id` is fixed to uuid. `noteImport` is an
upload and is skipped automatically.

TASK-7: Calendars. Ids are now module first (`calendarIndex`,
`calendarEventStore`, `calendarEventOccurrenceUpdate`,
`calendarEventTodoAttachmentIndex`, `calendarExternalAccount*`,
`calendarImport*`, …). Documented: the 7-month window of
`calendarEventIndex`, recurring occurrences, `uri` vs `id`, local times, and
series vs occurrence edits. The attachment responses are now the bare
envelope. The Event/Calendar schemas are described.

TASK-8: Contacts. Ids are now module first (`contactAddressBookIndex`,
`contactStore`, `contactPhotoIndex`, `contactImport*`, …). The JSON-string
email/phone/groups format and the fields that are ignored are documented.
`Contact.email`/`phone` items are fixed to objects.

TASK-9: Feeds. Ids are now module first (`feedSubscriptionIndex`,
`feedItemIndex`, `feedFriendIndex`, `feedTest`, `feedSearch`, …). The
`feedItemIndex` paging and its `meta` are documented, and the friend-feed and
test-feed responses are typed. Subscription/feed ids are fixed to uuid.

TASK-10: Finances. Ids are now `budget*` and `wealth*`. `updateWealthFieldValue`
(PUT that adds a value) became `wealthValueStore` and `updateWealthValue`
became `wealthValueUpdate`, with the difference spelled out.

TASK-11: Time Tracking (start/stop vs store, statistics range and response
shape, project delete cascades) and Check-in (legacy built-in endpoints vs
`checkInValues*`, tracker types and value ranges). `social_life` was added to
`checkInStore`.

TASK-12 to TASK-15: Libraries, all nine types. Ids are now module first
(`libraryBookIndex`, `libraryMusicIntegrationIndex`, `libraryLinkNewest`,
`libraryQuoteRandom`, …; owner: something like `libraries_music_index`).
Search/import say which provider they use and that they add nothing.
`recommend` gains the missing `unrated` enum. The book search gains its
missing `service` parameter. Deleting a link category deletes its links. Tag
item types and library ids are fixed to uuid. The `required` lists now match
the FormRequests.

TASK-16: Tags (shared across modules, `tagUpdate` body `title` → `name`),
Goals, Alerts (rules and suggestions explained), Dev Requests (admin-only
update), Clipboard (binary downloads now declare their media type and are
skipped), Shortcuts.

TASK-17: Dashboard quick-add (the body field is `content`, not `url`; detect
vs commit), Weather (unconfigured response), Statistics (admin-only,
instance-wide), Friends, in-app notifications and notification settings (the
missing `export_ready_*` and `movie_release_*` fields were added).

TASK-18: `x={"mcp": false}` on 16 single operations (external calendar
account store/update/connect, calendar/contact/feed import start/select, push
public key/subscribe/unsubscribe, friend requests). swagger-php serializes it
as `x-mcp: false` without warnings. The audit fails on any other `x-mcp`
value. `OPENAPI_MCP_EXCLUDED_PATHS` is now empty and is meant for areas.

TASK-19: `passkey*` → `authPasskey*`, `pushNotification*` →
`notificationPush*`, `userPlugin*` → `plugin*`, `aiProviderIndex` →
`pluginAiProviderIndex`. The prefix check applies to every operation, with
one prefix per tag (Finances: `budget`, `wealth`).

TASK-20: `OPENAPI_LLM_GAPS` is empty and stays as a constant. Added a check
that every operationId named in a description exists, which catches stale
references after renames.

TASK-21: `docs/STANDARDS.md` §2. The intro covers annotations as MCP tool
definitions. §2.5 is now module-first and stable ids. §2.6 points to the drift
test. New rules 2.7 (summary/description for a model), 2.8 (described params
and fields, provenance, filters/paging, `data`, binary media types), 2.9 (one
declared tag per module, the Libraries exception) and 2.10 (MCP exclusion).
Added a dated Decision for testing the annotations.

TASK-22: Backlog entries in `docs/backlog/`. That directory is the
hub-managed mount and gitignored, so they are not in this branch's commits:
`calendar-event-update-cannot-clear-fields`,
`contact-store-update-request-mismatch`,
`todo-recurrence-interval-column-range`, `library-movie-category-required`,
`inline-validation-to-formrequests`, plus a "ready" note in
`generate-mcp-tools-from-openapi-spec`.

TASK-23: `composer test` exits 0 (2509 tests; the warnings are the missing
`.env` in this container) and `composer analyse` exits 0. The spec builds
without swagger-php warnings, and operationIds are unique (`OpenApiSpecTest`).

## For the MCP generator

The area-level exclusion list for `config/mcp.php` (owner decisions OQ-B and
OQ-C, 2026-12-21). It is mirrored in `OPENAPI_MCP_EXCLUDED_TAGS` in
`tests/Unit/OpenApiLlmAuditTest.php`; keep the two in sync, or have the test
read `config/mcp.php` once it exists.

Excluded by tag:

| Tag | Reason |
| --- | --- |
| `Auth` | login, tokens, passkeys, password reset, account deletion |
| `Users` | account, password, profile image, admin user list |
| `User Settings` | app preferences and onboarding |
| `Widgets` | phone widgets, run with their own widget tokens |
| `Telegram` | bot connection tokens |
| `Export` | full data export as a download |
| `Health` | not a user action |
| `Plugins` | AI-provider keys and plugin configuration |
| `Integrations` | third-party integration settings |

Excluded single operations inside exposed modules (marked `x={"mcp": false}`
in their annotation):

| Operation | Reason |
| --- | --- |
| `calendarExternalAccountStore`, `calendarExternalAccountUpdate` | take third-party server credentials |
| `calendarExternalAccountConnect` | connects third-party calendars |
| `calendarImportStart`, `calendarImportSelect` | import from a third-party server with its credentials |
| `contactImportStart`, `contactImportSelect` | same, for contacts |
| `feedImportStart`, `feedImportSelect` | OPML feed import |
| `notificationPushPublicKey`, `notificationPushSubscribe`, `notificationPushUnsubscribe` | browser push subscriptions |
| `friendListFriendRequests`, `friendStoreFriendRequest`, `friendAcceptFriendRequest`, `friendRejectFriendRequest` | friend requests act on other people's accounts |

Uploads (`multipart/form-data` bodies) and binary responses
(`clipboardGetImage`, `clipboardGetFile`, `libraryCoverShow`,
`exportDownload`) are skipped by the generator itself and are not listed.

## Known issues / follow-ups

- The behaviour issues found while writing the annotations are in the
  backlog entries listed under TASK-22. The annotations describe the current
  behaviour; none was changed.
- `devRequestUpdate` (admins only) and `statisticsOverview` (admins only)
  stay exposed per OQ-C. The generator job may want to hide admin-only
  operations from non-admin tokens if MCP ever opens beyond admins.
- The drift test compares top-level keys and `required` only, not nested
  keys, types or enums.
- The audit's tag list duplicates the future `config/mcp.php` list until the
  generator lands.
- Libraries were done in one commit (TASK-12 to TASK-15 together), because
  they share one template.
