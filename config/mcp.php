<?php

return [

    /*
     * Unless this is set, routes/ai.php registers nothing and /mcp does not
     * exist, so self-hosted and production instances are unaffected.
     */
    'enabled' => (bool) env('MCP_ENABLED', false),

    /*
     * MCP tokens live in their own mcp_tokens table, not in Sanctum's.
     * Issue and revoke them with `php artisan app:mcp:token {email} [--revoke]`.
     */
    'token_expiry_days' => 30,

    /*
     * Tools are generated from the OpenAPI spec, one per operation. Left out: operations with one of these tags,
     * operations matching one of the paths (`METHOD /path`, `*` matches anything) and single operations marked
     * `x={"mcp": false}` in their annotation. Uploads and binary responses are skipped on their own.
     * OpenApiLlmAuditTest fails on an entry that matches no operation.
     */
    'excluded_tags' => [
        'Auth', // login, tokens, passkeys, account deletion
        'Users', // account, password, profile image, admin user list
        'User Settings', // app preferences and onboarding
        'Widgets', // phone widgets with their own tokens
        'Telegram', // bot connection tokens
        'Export', // full data export as a download
        'Health',
        'Plugins', // AI-provider keys and plugin configuration
        'Integrations',
    ],

    'excluded_paths' => [],

    // A tool result above this many bytes of JSON is cut, with a note to narrow the call.
    'max_response_bytes' => 50_000,

];
