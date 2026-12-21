<?php

namespace App\Mcp\Tools;

use App\Mcp\Middleware\AuthenticateMcpToken;
use App\Mcp\Services\McpDispatcher;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class OperationTool extends Tool
{
    /**
     * @param  array<string, array{in: string, name: string}>  $arguments  tool argument => where it goes in the request
     * @param  array<string, mixed>  $inputSchema
     * @param  array<string, mixed>|null  $outputSchema
     */
    public function __construct(
        string $name,
        string $title,
        string $description,
        public readonly string $method,
        public readonly string $path,
        public readonly array $arguments,
        private readonly array $inputSchema,
        private readonly ?array $outputSchema,
    ) {
        $this->name = $name;
        $this->title = $title;
        $this->description = $description;
    }

    public function handle(Request $request, McpDispatcher $dispatcher): Response|ResponseFactory
    {
        return $dispatcher->call($this, $request->all());
    }

    public function shouldRegister(HttpRequest $request): bool
    {
        return $this->isReadOnly() || !AuthenticateMcpToken::token($request)?->read_only;
    }

    public function isReadOnly(): bool
    {
        return $this->method === 'GET';
    }

    /** @return array<string, mixed> */
    public function annotations(): array
    {
        return [
            'readOnlyHint' => $this->isReadOnly(),
            'destructiveHint' => $this->method === 'DELETE',
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $tool = [
            'name' => $this->name(),
            'title' => $this->title(),
            'description' => $this->description(),
            'inputSchema' => $this->inputSchema,
            'annotations' => ['title' => $this->title(), ...$this->annotations()],
        ];

        if ($this->outputSchema !== null) {
            $tool['outputSchema'] = $this->outputSchema;
        }

        return $tool;
    }
}
