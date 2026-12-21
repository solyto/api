<?php

use App\Mcp\Services\McpToolGenerator;
use App\Mcp\Tools\OperationTool;

function generatorSpec(array $paths, array $schemas = []): array
{
    return [
        'openapi' => '3.0.0',
        'paths' => $paths,
        'components' => ['parameters' => [
            'Page' => ['name' => 'page', 'in' => 'query', 'description' => 'Page.', 'schema' => ['type' => 'integer']],
        ], 'schemas' => [
            'SuccessResponse' => ['type' => 'object', 'properties' => [
                'success' => ['type' => 'boolean'],
                'message' => ['type' => 'string'],
                'data' => ['type' => 'object', 'nullable' => true],
            ]],
            ...$schemas,
        ]],
    ];
}

function generatorOperation(string $operationId, array $extra = []): array
{
    return [
        'tags' => ['Things'],
        'summary' => 'Summary of ' . $operationId,
        'description' => 'Description of ' . $operationId,
        'operationId' => $operationId,
        'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/SuccessResponse']]]]],
        ...$extra,
    ];
}

function generatorData(array $data): array
{
    return ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => [
        'type' => 'object',
        'allOf' => [['$ref' => '#/components/schemas/SuccessResponse'], ['type' => 'object', 'properties' => ['data' => $data]]],
    ]]]]];
}

/** @return array<string, OperationTool> */
function generateTools(array $paths, array $schemas = []): array
{
    return collect(app(McpToolGenerator::class)->fromSpec(generatorSpec($paths, $schemas)))
        ->keyBy(fn (OperationTool $tool) => $tool->name())
        ->all();
}

describe('McpToolGenerator', function () {
    it('names a tool after its operationId in snake_case, described by summary and description', function () {
        $tool = generateTools(['/things' => ['get' => generatorOperation('thingIndex')]])['thing_index']->toArray();

        expect($tool['title'])->toBe('Summary of thingIndex')
            ->and($tool['description'])->toBe('Description of thing_index')
            ->and($tool['inputSchema'])->toEqual(['type' => 'object', 'properties' => (object) []]);
    });

    it('names other operations in descriptions by their tool names', function () {
        $tools = generateTools([
            '/things' => ['get' => generatorOperation('thingIndex', ['description' => 'Ids come from thingCategoryIndex, not fooBar.'])],
            '/categories' => ['get' => generatorOperation('thingCategoryIndex')],
        ]);

        expect($tools['thing_index']->description())->toBe('Ids come from thing_category_index, not fooBar.');
    });

    it('marks GET read-only and DELETE destructive', function () {
        $tools = generateTools([
            '/things' => ['get' => generatorOperation('thingIndex'), 'post' => generatorOperation('thingStore')],
            '/things/{thing}' => ['delete' => generatorOperation('thingDestroy')],
        ]);

        expect($tools['thing_index']->annotations())->toBe(['readOnlyHint' => true, 'destructiveHint' => false])
            ->and($tools['thing_store']->annotations())->toBe(['readOnlyHint' => false, 'destructiveHint' => false])
            ->and($tools['thing_destroy']->annotations())->toBe(['readOnlyHint' => false, 'destructiveHint' => true])
            ->and($tools['thing_destroy']->toArray()['annotations'])->toMatchArray(['title' => 'Summary of thingDestroy', 'destructiveHint' => true]);
    });

    it('merges path, query and body into one input schema', function () {
        $tool = generateTools(['/things/{thing}' => ['put' => generatorOperation('thingUpdate', [
            'parameters' => [
                ['name' => 'thing', 'in' => 'path', 'required' => true, 'description' => 'A thing id.', 'schema' => ['type' => 'string', 'format' => 'uuid']],
                ['name' => 'notify', 'in' => 'query', 'description' => 'Notify.', 'schema' => ['type' => 'boolean']],
                ['name' => 'X-Trace', 'in' => 'header', 'schema' => ['type' => 'string']],
            ],
            'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                'required' => ['title'],
                'properties' => [
                    'title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Title.'],
                    'due_at' => ['type' => 'string', 'nullable' => true, 'example' => '2026-12-24'],
                    'priority' => ['type' => 'string', 'nullable' => true, 'enum' => ['low', 'high']],
                ],
            ]]]],
        ])]])['thing_update'];

        expect($tool->toArray()['inputSchema'])->toBe([
            'type' => 'object',
            'properties' => [
                'thing' => ['type' => 'string', 'format' => 'uuid', 'description' => 'A thing id.'],
                'notify' => ['type' => 'boolean', 'description' => 'Notify.'],
                'title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Title.'],
                'due_at' => ['type' => ['string', 'null'], 'examples' => ['2026-12-24']],
                'priority' => ['type' => ['string', 'null'], 'enum' => ['low', 'high', null]],
            ],
            'required' => ['thing', 'title'],
        ])->and($tool->arguments)->toBe([
            'thing' => ['in' => 'path', 'name' => 'thing'],
            'notify' => ['in' => 'query', 'name' => 'notify'],
            'title' => ['in' => 'body', 'name' => 'title'],
            'due_at' => ['in' => 'body', 'name' => 'due_at'],
            'priority' => ['in' => 'body', 'name' => 'priority'],
        ])->and([$tool->method, $tool->path])->toBe(['PUT', '/things/{thing}']);
    });

    it('renames a parameter that shares its name with a body field', function () {
        $tool = generateTools(['/quotes/{quote}' => ['put' => generatorOperation('quoteUpdate', [
            'parameters' => [['name' => 'quote', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
            'requestBody' => ['content' => ['application/json' => ['schema' => ['properties' => ['quote' => ['type' => 'string']]]]]],
        ])]])['quote_update'];

        expect($tool->arguments)->toBe([
            'path_quote' => ['in' => 'path', 'name' => 'quote'],
            'quote' => ['in' => 'body', 'name' => 'quote'],
        ])->and($tool->toArray()['inputSchema']['required'])->toBe(['path_quote']);
    });

    it('resolves $refs in parameters and bodies, and stops at a recursive one', function () {
        $tool = generateTools(['/folders' => ['post' => generatorOperation('folderStore', [
            'parameters' => [['$ref' => '#/components/parameters/Page']],
            'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/FolderInput']]]],
        ])]], [
            'FolderInput' => ['required' => ['folder'], 'properties' => ['folder' => ['$ref' => '#/components/schemas/Folder']]],
            'Folder' => ['type' => 'object', 'properties' => [
                'name' => ['type' => 'string'],
                'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Folder']],
            ]],
        ])['folder_store'];

        expect($tool->toArray()['inputSchema']['properties'])->toBe([
            'page' => ['type' => 'integer', 'description' => 'Page.'],
            'folder' => ['type' => 'object', 'properties' => [
                'name' => ['type' => 'string'],
                'children' => ['type' => 'array', 'items' => ['type' => 'object']],
            ]],
        ])->and($tool->toArray()['inputSchema']['required'])->toBe(['folder']);
    });

    it('builds the output schema from the response data, without the envelope', function () {
        $tool = generateTools(['/things' => ['get' => generatorOperation('thingIndex', [
            'responses' => generatorData(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Thing']]),
        ])]], [
            'Thing' => ['type' => 'object', 'required' => ['id'], 'properties' => [
                'id' => ['type' => 'string', 'format' => 'uuid'],
                'kind' => ['type' => 'string', 'enum' => ['a', 'b']],
            ]],
        ])['thing_index'];

        expect($tool->toArray()['outputSchema'])->toBe(['type' => 'object', 'properties' => [
            'data' => ['type' => ['array', 'null'], 'items' => ['type' => ['object', 'null'], 'properties' => [
                'id' => ['type' => ['string', 'null']],
                'kind' => ['type' => ['string', 'null']],
            ]]],
            'meta' => ['type' => 'object'],
        ]]);
    });

    it('turns oneOf into anyOf in the output schema, so a nullable $ref accepts an object and null', function () {
        $tool = generateTools(['/things/{id}' => ['get' => generatorOperation('thingShow', [
            'responses' => generatorData(['type' => 'object', 'properties' => [
                'owner' => ['oneOf' => [['$ref' => '#/components/schemas/Owner'], ['type' => 'object', 'nullable' => true, 'enum' => [null]]]],
            ]]),
        ])]], [
            'Owner' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
        ])['thing_show'];

        expect($tool->toArray()['outputSchema']['properties']['data']['properties']['owner'])->toBe(['anyOf' => [
            ['type' => ['object', 'null'], 'properties' => ['id' => ['type' => ['integer', 'null']]]],
            ['type' => ['object', 'null']],
        ]]);
    });

    it('accepts 0 and 1 for booleans in the output schema, but not in the input schema', function () {
        $tool = generateTools(['/things' => ['post' => generatorOperation('thingStore', [
            'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                'done' => ['type' => 'boolean', 'description' => 'Done.'],
            ]]]]],
            'responses' => generatorData(['type' => 'object', 'properties' => ['done' => ['type' => 'boolean']]]),
        ])]])['thing_store']->toArray();

        expect($tool['outputSchema']['properties']['data']['properties']['done'])->toBe(['type' => ['boolean', 'null', 'integer']])
            ->and($tool['inputSchema']['properties']['done']['type'])->toBe('boolean');
    });

    it('declares null data for a bare envelope and no output schema without a JSON response', function () {
        $tools = generateTools([
            '/things/{thing}' => ['delete' => generatorOperation('thingDestroy')],
            '/things/{thing}/touch' => ['post' => generatorOperation('thingTouch', ['responses' => ['204' => ['description' => 'Done']]])],
        ]);

        expect($tools['thing_destroy']->toArray()['outputSchema']['properties']['data'])->toBe(['type' => 'null'])
            ->and($tools['thing_touch']->toArray())->not->toHaveKey('outputSchema');
    });

    it('leaves out excluded tags, excluded paths and operations marked x-mcp false', function () {
        config(['mcp.excluded_tags' => ['Secret'], 'mcp.excluded_paths' => ['DELETE /things/*']]);

        $tools = generateTools([
            '/things' => ['get' => generatorOperation('thingIndex'), 'post' => generatorOperation('thingStore', ['x-mcp' => false])],
            '/things/{thing}' => ['get' => generatorOperation('thingShow'), 'delete' => generatorOperation('thingDestroy')],
            '/secrets' => ['get' => generatorOperation('secretIndex', ['tags' => ['Secret']])],
        ]);

        expect(array_keys($tools))->toBe(['thing_index', 'thing_show']);
    });

    it('skips uploads and binary responses', function () {
        $tools = generateTools([
            '/things' => ['post' => generatorOperation('thingUpload', ['requestBody' => ['content' => ['multipart/form-data' => ['schema' => ['type' => 'object']]]]])],
            '/things/{thing}/image' => ['get' => generatorOperation('thingImage', ['responses' => ['200' => ['description' => 'Image', 'content' => ['image/*' => ['schema' => ['type' => 'string', 'format' => 'binary']]]]]])],
            '/things/{thing}' => ['get' => generatorOperation('thingShow')],
        ]);

        expect(array_keys($tools))->toBe(['thing_show']);
    });

    it('generates a tool from every exposed operation of the real spec', function () {
        $spec = buildOpenApiSpec()['spec'];
        $tools = app(McpToolGenerator::class)->fromSpec($spec);
        $todoStore = collect($tools)->first(fn (OperationTool $tool) => $tool->name() === 'todo_store')->toArray();

        expect(count($tools))->toBeGreaterThan(200)
            ->and(collect($tools)->map(fn (OperationTool $tool) => $tool->name())->duplicates()->all())->toBe([])
            ->and($todoStore['inputSchema']['required'])->toBe(['title'])
            ->and($todoStore['inputSchema']['properties']['category_id']['description'])->toContain('todo_category_index')
            ->and($todoStore['outputSchema']['properties']['data']['properties'])->toHaveKey('title')
            ->and($todoStore['outputSchema']['properties']['data']['properties']['category'])->toHaveKey('anyOf')
            ->and(collect($tools)->filter(fn (OperationTool $tool) => str_contains(json_encode($tool->toArray()['outputSchema'] ?? []), '"oneOf"'))->map->name()->values()->all())->toBe([]);
    });
});
