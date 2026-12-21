# Brief: OpenAPI spec descriptive enough for LLMs

type: feature
id: chrissy
branch: feature/chrissy_openapi-spec-descriptive-enough-for-llms
date: 2026-12-21
author: Leander Muskalla

## What

Enrich the OpenAPI annotations so a model that has never seen solyto can pick
the right operation and call it correctly on the first try. The MCP tools
will be generated from the spec, and the user's MCP client searches tools by
name and description, so the annotations become both the tool documentation
and the search index.

- **An audit** (artisan command or test) that lists gaps per operation:
  missing `description`, parameters without description, query filters not
  annotated, request bodies without a schema, responses without a `data`
  schema, operations without a tag. It makes the work measurable and keeps it
  from regressing.
- **Per operation:** a short `summary` plus a one-to-two sentence
  `description` saying what it does and when to use it, especially where
  operations look alike (`todoIndex` vs `todoListDueDate`).
- **Per parameter and body field:** a description, plus enums, formats,
  ranges and defaults where they exist. Ids say where they come from ("a todo
  id from `todoIndex`").
- **Query filters, pagination and sorting** are annotated wherever the
  endpoint supports them.
- **Request bodies match the FormRequest rules** and response schemas match
  the Resources.
- **Tags are consistent**, one per module, because they will become MCP
  toolsets (e.g. `Check-in` and `Check-In` are both in use today).
- **Decide which operations MCP must not expose** and mark them. Single
  operations inside an exposed module get `x={"mcp": false}` in their
  annotation; whole areas (e.g. `Auth`, `Users`, `User Settings`, `Widgets`,
  `Telegram`) are listed by tag or path for the generator's central exclusion
  list in `config/mcp.php`. Uploads and binary responses are skipped
  automatically by the generator and need no marking.
- Work module by module, starting with Todos and Notes so the MCP generator
  can be tried on them early.

## Why

Today most operations have only a terse summary ("List todos"), which is not
enough for a model to choose between similar endpoints or fill in parameters,
so generated MCP tools would be hard to find and easy to misuse.

## Out of scope

- Making the spec build and cover every route (`openapi-spec-builds-reliably`,
  which comes first).
- Any MCP code.
- Changing endpoint behaviour. If an annotation can't be written honestly
  because the endpoint is confusing, note it as a separate backlog entry.

## Notes

- Write for a model, not a human skimming Swagger UI: concrete, unambiguous,
  no marketing. Say what an operation does not do when that is a likely
  mistake (e.g. "replaces all tags").
- Drift between annotations and FormRequests/Resources is the main risk once
  the spec drives the MCP. Decide in this job whether to accept it (a 422
  lets the model correct itself) or add a test comparing annotated request
  bodies with FormRequest rules.
- The exclusion mechanism (`x-mcp` and the `config/mcp.php` list) belongs
  to the MCP generator job. If that job hasn't landed yet, add the `x-mcp`
  annotations anyway (they are inert until then) and record the area-level
  tag/path list in this job's notes for the generator to pick up.
- **Normalize `operationId`s to module first** (`storeWealthField` →
  `wealthFieldStore`, `listFriendFeeds` → `friendFeedIndex`-style), because
  the MCP tool name is the `operationId` in snake_case. Today both patterns
  are in use. This only changes the spec, not routes or responses. Keep them
  unique and stable afterwards; renaming one later breaks MCP users.
- Docs conventions for annotations are in `docs/STANDARDS.md` (OpenAPI
  section); extend that section with the rules this job settles on.



Owner decisions

OQ-A: the Libraries tag(s). The brief says "one tag per module", and Libraries is one module with nine Libraries - X tags and roughly 90 operations. Collapsing them gives one toolset of about 90 tools. Keeping them gives nine toolsets and breaks the literal rule. TASK-3 makes all other tags consistent but leaves Libraries alone until this is answered. The Libraries tasks (TASK-12 to TASK-15) apply whichever answer comes.
-> one tag per module where it makes sense. libraries have a good reason of doing things differently. The tools however should result in something like libraries_music_index.

OQ-B: the Notifications tag covers in-app notifications (Users/NotificationController) and push/settings (Notifications module). Proposed: keep one Notifications tag and exclude push subscribe/unsubscribe/public-key from MCP. Confirm.
Confirmed.

OQ-C: exposure of borderline areas. Proposed excluded: Auth, Users, User Settings, Widgets, Telegram, Export, Health, Plugins (AI-provider and plugin config), Integrations, and the connect/import flows that take third-party credentials or URLs (ExternalCalendar* account store/update/connect, calendar/contact/feed import* start/select). Proposed exposed: Friends read-only (friendListFriends; requests excluded), Dashboard quick-add, Weather, Statistics. TASK-2 records this list. A human should confirm it before the generator job uses it.
Agree with all.