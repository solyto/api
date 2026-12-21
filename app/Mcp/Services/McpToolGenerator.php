<?php

namespace App\Mcp\Services;

use App\Mcp\Tools\OperationTool;
use App\Shared\Services\OpenApiSpecService;
use Illuminate\Support\Str;

class McpToolGenerator
{
    private const array HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];
    private const string JSON = 'application/json';
    private const string MULTIPART = 'multipart/form-data';
    private const string ENVELOPE_REF = '#/components/schemas/SuccessResponse';
    private const array PARAMETER_LOCATIONS = ['path', 'query'];

    // A tool result may be shortened to fit the size cap, so the output schema documents the shape without
    // the keywords a shortened or slightly drifted value would fail (MCP clients validate results against it).
    private const array OUTPUT_DROPPED_KEYWORDS = ['required', 'enum', 'format', 'pattern', 'minLength', 'maxLength', 'minimum', 'maximum', 'minItems', 'maxItems'];

    /** @var array<string, mixed> */
    private array $spec = [];

    /** @var array<string, string> operationId => tool name */
    private array $toolNames = [];

    public function __construct(private readonly OpenApiSpecService $specs) {}

    /** @return list<OperationTool> */
    public function tools(): array
    {
        return $this->fromSpec($this->specs->spec());
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return list<OperationTool>
     */
    public function fromSpec(array $spec): array
    {
        $this->spec = $spec;
        $this->toolNames = [];

        $operations = [];
        foreach ($spec['paths'] ?? [] as $path => $item) {
            foreach (self::HTTP_METHODS as $method) {
                if (isset($item[$method]['operationId'])) {
                    $operations[] = [strtoupper($method), $path, $item[$method]];
                    $this->toolNames[$item[$method]['operationId']] = self::toolName($item[$method]['operationId']);
                }
            }
        }

        $tools = [];
        foreach ($operations as [$method, $path, $operation]) {
            if (!$this->isExcluded($method, $path, $operation) && !$this->isSkipped($operation)) {
                $tools[] = $this->tool($method, $path, $operation);
            }
        }

        return $tools;
    }

    public static function toolName(string $operationId): string
    {
        return Str::snake($operationId);
    }

    /** @param  array<string, mixed>  $operation */
    public function isExcluded(string $method, string $path, array $operation): bool
    {
        if (($operation['x-mcp'] ?? true) === false || array_intersect($operation['tags'] ?? [], config('mcp.excluded_tags')) !== []) {
            return true;
        }

        foreach (config('mcp.excluded_paths') as $pattern) {
            if (fnmatch($pattern, $method . ' ' . $path, FNM_NOESCAPE)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $operation */
    public function isSkipped(array $operation): bool
    {
        if (isset($operation['requestBody']['content'][self::MULTIPART])) {
            return true;
        }

        foreach ($operation['responses'] ?? [] as $status => $response) {
            if (self::isSuccess($status) && isset($response['content']) && !isset($response['content'][self::JSON])) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $operation */
    private function tool(string $method, string $path, array $operation): OperationTool
    {
        $body = $this->objectProperties($operation['requestBody']['content'][self::JSON]['schema'] ?? []);

        $properties = [];
        $required = [];
        $arguments = [];

        foreach ($operation['parameters'] ?? [] as $parameter) {
            $parameter = $this->resolve($parameter);
            if (!in_array($parameter['in'], self::PARAMETER_LOCATIONS, true)) {
                continue;
            }

            $argument = isset($body['properties'][$parameter['name']]) ? $parameter['in'] . '_' . $parameter['name'] : $parameter['name'];
            $schema = $parameter['schema'] ?? ['type' => 'string'];
            if (isset($parameter['description'])) {
                $schema['description'] = $parameter['description'];
            }

            $properties[$argument] = $this->convert($schema);
            $arguments[$argument] = ['in' => $parameter['in'], 'name' => $parameter['name']];
            if ($parameter['required'] ?? false) {
                $required[] = $argument;
            }
        }

        foreach ($body['properties'] as $name => $schema) {
            $properties[$name] = $this->convert($schema);
            $arguments[$name] = ['in' => 'body', 'name' => $name];
        }
        $required = [...$required, ...$body['required']];

        $inputSchema = ['type' => 'object', 'properties' => $properties === [] ? (object) [] : $properties];
        if ($required !== []) {
            $inputSchema['required'] = array_values(array_unique($required));
        }

        return new OperationTool(
            name: self::toolName($operation['operationId']),
            title: $operation['summary'] ?? $operation['operationId'],
            description: $this->text($operation['description'] ?? $operation['summary'] ?? ''),
            method: $method,
            path: $path,
            arguments: $arguments,
            inputSchema: $inputSchema,
            outputSchema: $this->outputSchema($operation),
        );
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>|null
     */
    private function outputSchema(array $operation): ?array
    {
        foreach ($operation['responses'] ?? [] as $status => $response) {
            if (!self::isSuccess($status) || !isset($response['content'][self::JSON]['schema'])) {
                continue;
            }

            $envelope = $this->objectProperties($response['content'][self::JSON]['schema'], skipEnvelope: true)['properties'];
            $data = isset($envelope['data']) ? $this->convert($envelope['data'], lenient: true) : ['type' => 'null'];
            $meta = isset($envelope['meta']) ? $this->convert($envelope['meta'], lenient: true) : ['type' => 'object'];

            return ['type' => 'object', 'properties' => ['data' => $data, 'meta' => $meta]];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array{properties: array<string, array<string, mixed>>, required: list<string>}
     */
    private function objectProperties(array $schema, bool $skipEnvelope = false): array
    {
        if ($skipEnvelope && ($schema['$ref'] ?? null) === self::ENVELOPE_REF) {
            return ['properties' => [], 'required' => []];
        }

        $schema = $this->resolve($schema);
        $properties = $schema['properties'] ?? [];
        $required = $schema['required'] ?? [];

        foreach ($schema['allOf'] ?? [] as $part) {
            $merged = $this->objectProperties($part, $skipEnvelope);
            $properties += $merged['properties'];
            $required = [...$required, ...$merged['required']];
        }

        return ['properties' => $properties, 'required' => $required];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $refs  the references being inlined above this schema
     * @return array<string, mixed>
     */
    private function convert(array $schema, bool $lenient = false, array $refs = []): array
    {
        if (isset($schema['$ref'])) {
            $ref = $schema['$ref'];
            if (in_array($ref, $refs, true)) {
                return ['type' => 'object'];
            }

            return $this->convert($this->resolve($schema), $lenient, [...$refs, $ref]);
        }

        $nullable = ($schema['nullable'] ?? false) === true || $lenient;
        unset($schema['nullable'], $schema['xml'], $schema['externalDocs'], $schema['discriminator']);

        if (array_key_exists('example', $schema)) {
            $schema['examples'] = [$schema['example']];
            unset($schema['example']);
        }

        if ($lenient) {
            $schema = array_diff_key($schema, array_flip(self::OUTPUT_DROPPED_KEYWORDS));

            // Without enum, swagger-php's nullable $ref (oneOf [$ref, {enum: [null]}]) has two branches that both
            // match every value, and oneOf would reject them all.
            if (isset($schema['oneOf'])) {
                $schema['anyOf'] = [...$schema['anyOf'] ?? [], ...$schema['oneOf']];
                unset($schema['oneOf']);
            }
        }

        if (isset($schema['description'])) {
            $schema['description'] = $this->text($schema['description']);
        }

        if (isset($schema['properties'])) {
            $properties = array_map(fn (array $property) => $this->convert($property, $lenient, $refs), $schema['properties']);
            $schema['properties'] = $properties === [] ? (object) [] : $properties;
        }

        if (isset($schema['items'])) {
            $schema['items'] = $this->convert($schema['items'], $lenient, $refs);
        }

        if (isset($schema['additionalProperties']) && is_array($schema['additionalProperties'])) {
            $schema['additionalProperties'] = $this->convert($schema['additionalProperties'], $lenient, $refs);
        }

        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            if (isset($schema[$keyword])) {
                $schema[$keyword] = array_map(fn (array $part) => $this->convert($part, $lenient, $refs), $schema[$keyword]);
            }
        }

        if ($nullable && isset($schema['type'])) {
            $schema['type'] = array_values(array_unique([...(array) $schema['type'], 'null']));
            if (isset($schema['enum'])) {
                $schema['enum'] = array_values(array_unique([...$schema['enum'], null], SORT_REGULAR));
            }
        }

        // Boolean columns without a boolean cast come back as 0/1, and the REST contract keeps them that way.
        if ($lenient && in_array('boolean', (array) ($schema['type'] ?? []), true)) {
            $schema['type'] = array_values(array_unique([...(array) $schema['type'], 'integer']));
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function resolve(array $schema): array
    {
        $seen = [];

        while (isset($schema['$ref']) && !isset($seen[$schema['$ref']])) {
            $seen[$schema['$ref']] = true;
            $node = $this->spec;
            foreach (explode('/', substr($schema['$ref'], 2)) as $segment) {
                $node = $node[$segment] ?? [];
            }
            $schema = $node;
        }

        return $schema;
    }

    // The descriptions name other operations by operationId; the model sees them as tools.
    private function text(string $text): string
    {
        return preg_replace_callback('/\b[a-z][A-Za-z0-9]*[A-Z][A-Za-z0-9]*\b/', fn (array $match) => $this->toolNames[$match[0]] ?? $match[0], $text);
    }

    private static function isSuccess(int|string $status): bool
    {
        return str_starts_with((string) $status, '2');
    }
}
