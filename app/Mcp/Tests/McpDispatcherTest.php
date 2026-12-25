<?php

use App\Api\DevRequests\Models\DevRequest;
use App\Api\Notes\Models\Note;
use App\Api\Todos\Models\Todo;
use App\Api\Todos\Models\TodoCategory;
use App\Api\Todos\Models\TodoSubtask;
use App\Api\Todos\Services\TodoService;
use App\Mcp\Middleware\AuthenticateMcpToken;
use App\Mcp\Services\McpDispatcher;
use App\Mcp\Services\McpTokenService;
use App\Mcp\Services\McpToolGenerator;
use App\Mcp\Tools\OperationTool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => enableMcp());

describe('MCP tool calls', function () {
    it('returns only data from the route', function () {
        $admin = mcpAdmin();
        Todo::factory()->forUser($admin)->create(['title' => 'Buy milk', 'is_completed' => false]);
        Todo::factory()->forUser(makeUser())->create(['title' => 'Someone else\'s', 'is_completed' => false]);

        $result = mcpCall($this, mcpToken($admin), 'todo_index');

        expect($result['isError'])->toBeFalse()
            ->and($result['structuredContent'])->toHaveKeys(['data'])
            ->and($result['structuredContent'])->not->toHaveKeys(['success', 'message', 'timestamp'])
            ->and(collect($result['structuredContent']['data'])->pluck('title')->all())->toBe(['Buy milk'])
            ->and(json_decode($result['content'][0]['text'], true))->toBe($result['structuredContent']);
    });

    it('returns a todo with category and subtasks in a shape its output schema allows', function () {
        $admin = mcpAdmin();
        $token = mcpToken($admin);
        $category = TodoCategory::factory()->create(['user_id' => $admin->id]);
        $todo = Todo::factory()->forUser($admin)->create(['is_completed' => false, 'category_id' => $category->id]);
        TodoSubtask::factory()->create(['todo_id' => $todo->id, 'is_completed' => false]);

        $schema = collect(mcpRequest($this, $token)->json('result.tools'))->firstWhere('name', 'todo_index')['outputSchema'];
        $item = $schema['properties']['data']['items']['properties'];
        $result = mcpCall($this, $token, 'todo_index');
        $returned = $result['structuredContent']['data'][0];

        expect($result['isError'])->toBeFalse()
            ->and($returned['category']['id'])->toBe($category->id)
            ->and($item['category'])->toHaveKey('anyOf')->not->toHaveKey('oneOf')
            ->and($item['subtasks']['items']['properties']['is_completed']['type'])->toContain(get_debug_type($returned['subtasks'][0]['is_completed']) === 'int' ? 'integer' : 'boolean');
    });

    it('types the event id as an integer in the calendar event output schema, as the API returns it', function () {
        $schema = collect(mcpRequest($this, mcpToken(mcpAdmin()))->json('result.tools'))->firstWhere('name', 'calendar_event_upcoming')['outputSchema'];

        expect($schema['properties']['data']['items']['properties']['id']['type'])->toContain('integer')->not->toContain('string');
    });

    it('creates through the route as the token\'s user', function () {
        $admin = mcpAdmin();

        $result = mcpCall($this, mcpToken($admin), 'todo_store', ['title' => 'Call mum', 'priority' => 'high']);

        expect($result['isError'])->toBeFalse()
            ->and($result['structuredContent']['data']['title'])->toBe('Call mum')
            ->and(Todo::sole())->user_id->toBe($admin->id)->priority->toBe('high');
    });

    it('gets the data a current client gets', function () {
        DevRequest::factory()->waitingForUser()->create();

        $result = mcpCall($this, mcpToken(mcpAdmin()), 'dev_request_index');

        expect($result['structuredContent']['data'][0]['status'])->toBe('waiting-for-user');
    });

    it('fills path parameters and the JSON body', function () {
        $admin = mcpAdmin();
        $todo = Todo::factory()->forUser($admin)->create(['title' => 'Old', 'is_completed' => false]);

        $result = mcpCall($this, mcpToken($admin), 'todo_update', ['todo' => $todo->id, 'title' => 'New', 'is_completed' => true]);

        expect($result['isError'])->toBeFalse()
            ->and($todo->fresh())->title->toBe('New')->is_completed->toBeTrue();
    });

    it('returns the validation errors the REST endpoint returns', function () {
        $admin = mcpAdmin();
        $payload = ['title' => str_repeat('a', 256), 'priority' => 'urgent'];

        $result = mcpCall($this, mcpToken($admin), 'todo_store', $payload);
        $rest = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/todos', $payload)->assertUnprocessable();

        expect($result['isError'])->toBeTrue()
            ->and(json_decode($result['content'][0]['text'], true))->toBe(['message' => $rest->json('message'), 'errors' => $rest->json('errors')])
            ->and(Todo::count())->toBe(0);
    });

    it('cannot touch another user\'s data', function () {
        $todo = Todo::factory()->forUser(makeUser())->create(['title' => 'Theirs']);

        $result = mcpCall($this, mcpToken(mcpAdmin()), 'todo_update', ['todo' => $todo->id, 'title' => 'Mine']);

        expect($result['isError'])->toBeTrue()
            ->and($result['content'][0]['text'])->not->toContain('Theirs')
            ->and($todo->fresh()->title)->toBe('Theirs');
    });

    it('keeps a path argument inside its route', function () {
        $result = mcpCall($this, mcpToken(mcpAdmin()), 'todo_update', ['todo' => '../../users/me', 'title' => 'x']);

        expect($result['isError'])->toBeTrue()
            ->and(json_decode($result['content'][0]['text'], true)['message'])->toBe('The requested resource was not found.');
    });

    it('refuses a call without its path argument', function () {
        $result = mcpCall($this, mcpToken(mcpAdmin()), 'todo_update', ['title' => 'x']);

        expect($result['isError'])->toBeTrue()
            ->and($result['content'][0]['text'])->toBe('The argument todo is required.');
    });

    it('hides server errors behind a generic message', function () {
        $this->mock(TodoService::class)->shouldReceive('list')->andThrow(new RuntimeException('secret internals'));

        $result = mcpCall($this, mcpToken(mcpAdmin()), 'todo_index');

        expect($result['isError'])->toBeTrue()
            ->and($result['content'][0]['text'])->toBe('The request failed on the server. Try again later.');
    });

    it('counts a call once toward the API traffic', function () {
        $admin = mcpAdmin();

        mcpCall($this, mcpToken($admin), 'todo_index');

        expect(RateLimiter::attempts("api-traffic:{$admin->id}"))->toBe(1);
    });

    it('keeps the route\'s own rate limit', function () {
        Notification::fake();
        $token = mcpToken(mcpAdmin());
        $payload = ['type' => 'feature', 'title' => 'Dark mode', 'description' => 'Please.'];

        for ($i = 0; $i < 10; $i++) {
            expect(mcpCall($this, $token, 'dev_request_store', $payload)['isError'])->toBeFalse();
        }
        $result = mcpCall($this, $token, 'dev_request_store', $payload);

        expect($result['isError'])->toBeTrue()
            ->and(json_decode($result['content'][0]['text'], true)['message'])->toBe('Too many requests. Please slow down.');
    });

    it('restores the outer request and auth state afterwards', function () {
        $admin = mcpAdmin();
        $outer = Request::create('/mcp', 'POST');
        $outer->attributes->set(AuthenticateMcpToken::TOKEN_ATTRIBUTE, app(McpTokenService::class)->issue($admin)['model']);
        app()->instance('request', $outer);
        $guard = Auth::getDefaultDriver();
        $tool = collect(app(McpToolGenerator::class)->tools())->first(fn (OperationTool $tool) => $tool->name() === 'todo_index');

        $result = app(McpDispatcher::class)->call($tool, []);

        expect($result->getStructuredContent())->toBe(['data' => []])
            ->and(app('request'))->toBe($outer)
            ->and(request())->toBe($outer)
            ->and(Auth::getDefaultDriver())->toBe($guard)
            ->and(Auth::guard('sanctum')->hasUser())->toBeFalse();
    });
});

describe('MCP response size', function () {
    it('drops items off the end of a list that is too large, with a note', function () {
        config(['mcp.max_response_bytes' => 3000]);
        $admin = mcpAdmin();
        Todo::factory()->forUser($admin)->count(20)->create(['is_completed' => false]);

        $result = mcpCall($this, mcpToken($admin), 'todo_index');
        $count = count($result['structuredContent']['data']);

        expect($count)->toBeGreaterThan(0)->toBeLessThan(20)
            ->and($result['structuredContent']['meta']['truncated'])->toContain('filters or pagination')
            ->and(strlen(json_encode($result['structuredContent'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))->toBeLessThanOrEqual(3000);
    });

    it('shortens long text in a single result that is too large', function () {
        config(['mcp.max_response_bytes' => 2000]);
        $admin = mcpAdmin();
        $note = Note::factory()->forUser($admin)->create(['title' => 'Long', 'content' => str_repeat('word ', 2000)]);

        $result = mcpCall($this, mcpToken($admin), 'note_show', ['note' => $note->id]);
        $data = $result['structuredContent']['data'];

        expect($data['title'])->toBe('Long')
            ->and($data['content'])->toEndWith('…')
            ->and(strlen($data['content']))->toBeLessThan(2000)
            ->and($result['structuredContent']['meta']['truncated'])->toBeString();
    });

    it('leaves a result under the cap alone', function () {
        $admin = mcpAdmin();
        Todo::factory()->forUser($admin)->count(3)->create(['is_completed' => false]);

        $result = mcpCall($this, mcpToken($admin), 'todo_index');

        expect($result['structuredContent']['data'])->toHaveCount(3)
            ->and($result['structuredContent'])->not->toHaveKey('meta');
    });
});

describe('MCP read-only tokens', function () {
    it('list only the tools that read', function () {
        $tools = collect(mcpRequest($this, mcpToken(mcpAdmin(), readOnly: true))->assertOk()->json('result.tools'));

        expect($tools)->not->toBeEmpty()
            ->and($tools->pluck('annotations.readOnlyHint')->unique()->all())->toBe([true])
            ->and($tools->pluck('name'))->toContain('todo_index')->not->toContain('todo_store');
    });

    it('can read', function () {
        expect(mcpCall($this, mcpToken(mcpAdmin(), readOnly: true), 'todo_index')['isError'])->toBeFalse();
    });

    it('cannot call a tool that writes', function () {
        $response = mcpRequest($this, mcpToken(mcpAdmin(), readOnly: true), 'tools/call', ['name' => 'todo_store', 'arguments' => ['title' => 'x']]);

        expect($response->json('error.message'))->toBe('Tool [todo_store] not found.')
            ->and(Todo::count())->toBe(0);
    });

    it('is refused by the dispatcher too', function () {
        $admin = mcpAdmin();
        $outer = Request::create('/mcp', 'POST');
        $outer->attributes->set(AuthenticateMcpToken::TOKEN_ATTRIBUTE, app(McpTokenService::class)->issue($admin, readOnly: true)['model']);
        app()->instance('request', $outer);
        $tool = collect(app(McpToolGenerator::class)->tools())->first(fn (OperationTool $tool) => $tool->name() === 'todo_store');

        $result = app(McpDispatcher::class)->call($tool, ['title' => 'x']);

        expect($result->isError())->toBeTrue()
            ->and(Todo::count())->toBe(0);
    });
});
