<?php

// Every tool the MCP server exposes, so a change in exposure shows up in the diff. After an intended change,
// regenerate the fixture with the names the failure prints.
const MCP_TOOLS_SNAPSHOT = __DIR__ . '/../../../tests/Fixtures/mcp-tools.txt';

it('exposes exactly the tools in the snapshot', function () {
    enableMcp();

    $names = collect(mcpRequest($this, mcpToken(mcpAdmin()))->assertOk()->json('result.tools'))->pluck('name')->sort()->values()->all();
    $snapshot = array_values(array_filter(explode("\n", file_get_contents(MCP_TOOLS_SNAPSHOT))));

    expect($names)->toBe($snapshot, "The exposed MCP tools changed. Exposed now:\n" . implode("\n", $names));
});
