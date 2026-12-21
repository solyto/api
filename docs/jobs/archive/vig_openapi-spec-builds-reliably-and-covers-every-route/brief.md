# Brief: OpenAPI spec builds reliably and covers every route

type: feature
id: vig
branch: feature/vig_openapi-spec-builds-reliably-and-covers-every-route
date: 2026-12-21
author: Leander Muskalla

## What

Make the OpenAPI spec something other code can depend on: it always builds,
it is valid, and it covers every `/api/v1` route. This is the foundation for
generating MCP tools from the spec (see `openapi-spec-descriptive-for-llms`
and `generate-mcp-tools-from-openapi-spec`), so a broken or incomplete spec has to
fail tests instead of going unnoticed.

- `php artisan l5-swagger:generate` succeeds. It currently fails with
  `Required @OA\Info() not found`, although `app/OpenApi/OpenApiSpec.php`
  declares one.
- A test that builds the spec and fails when it is invalid.
- A test that every `/api/v1` route has a matching operation (method + path)
  and that every `operationId` is unique.
- The generated spec is available at runtime where the MCP server can read it
  (built at deploy or cached on first use; how is up to the developer).

## Why

The spec is about to become the source of the MCP tools, so a spec that
silently fails to build or misses routes would silently break or hide MCP
features.

## Out of scope

- Improving descriptions, parameters or schemas (that is
  `openapi-spec-descriptive-for-llms`).
- Anything in `app/Mcp/`.
- Moving from docblock annotations to PHP attributes.

## Notes

- Spot count: 328 annotated operations against roughly 348 `/api/v1` routes,
  so a handful of routes are missing annotations.
- While checking the build failure, `laravel/mcp` was in `composer.lock` but
  missing from `vendor/` in the agent's environment. Run `composer install`
  first and re-check before chasing the `@OA\Info` error; it may be
  environmental. `zircote/swagger-php` is 6.16 (attributes preferred,
  docblocks via `doctrine/annotations`).
- Scan paths are in `config/l5-swagger.php` (`app/OpenApi`, `app/Api`,
  `app/Plugins`).
- Routes that will never be exposed through MCP (auth, DAV, webhooks) still
  belong in the coverage test if they are under `/api/v1`; an explicit
  exclusion list is fine for anything that should stay undocumented.
