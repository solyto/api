<?php

namespace App\Mcp\Services;

use App\Api\Users\Models\User;
use App\Mcp\Middleware\AuthenticateMcpToken;
use App\Mcp\Tools\OperationTool;
use App\Shared\Middleware\TrackApiTraffic;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

// Runs a tool call as an internal request to its REST route, as the token's user, so the route's middleware,
// FormRequest, ownership checks and Resource apply unchanged.
class McpDispatcher
{
    private const string API_PREFIX = '/api/v1';
    private const string JSON = 'application/json';
    private const string TRUNCATED_NOTE = 'The result was too large and was shortened. Use the tool\'s filters or pagination to get the rest.';
    private const string SERVER_ERROR = 'The request failed on the server. Try again later.';
    private const string CLIENT_ERROR = 'The request failed.';

    public function __construct(
        private readonly Application $app,
        private readonly Kernel $kernel,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function call(OperationTool $tool, array $input): Response|ResponseFactory
    {
        $token = AuthenticateMcpToken::token($this->app->make('request'));

        if ($token === null) {
            return Response::error('Unauthenticated.');
        }

        if ($token->read_only && !$tool->isReadOnly()) {
            return Response::error('This MCP token is read-only; only tools that read are allowed.');
        }

        $request = $this->request($tool, $input);

        if (is_string($request)) {
            return Response::error($request);
        }

        return $this->result($this->dispatch($request, $token->user));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function request(OperationTool $tool, array $input): Request|string
    {
        $path = $tool->path;
        $query = [];
        $body = [];

        foreach ($input as $argument => $value) {
            $target = $tool->arguments[$argument] ?? null;

            if ($target === null) {
                continue;
            }

            if ($target['in'] === 'path') {
                if (!is_scalar($value) || (string) $value === '') {
                    return "The argument {$argument} must be a non-empty string or number.";
                }
                $path = str_replace('{' . $target['name'] . '}', rawurlencode((string) $value), $path);
            } elseif ($target['in'] === 'query') {
                $query[$target['name']] = self::queryValue($value);
            } else {
                $body[$target['name']] = $value;
            }
        }

        if (preg_match('/\{([^}]+)}/', $path, $missing)) {
            return "The argument {$missing[1]} is required.";
        }

        $outer = $this->app->make('request');
        $uri = self::API_PREFIX . $path . ($query === [] ? '' : '?' . http_build_query($query));
        $server = [
            'HTTP_ACCEPT' => self::JSON,
            'CONTENT_TYPE' => self::JSON,
            'HTTP_HOST' => $outer->getHttpHost(),
            'HTTPS' => $outer->isSecure() ? 'on' : 'off',
            'REMOTE_ADDR' => $outer->server->get('REMOTE_ADDR'),
            // Section 13's fallbacks for old frontends (e.g. older dev request statuses) are not for the MCP.
            'HTTP_X_CLIENT_VERSION' => config('app.version'),
        ];
        $content = $tool->method === 'GET' ? null : json_encode((object) $body, JSON_THROW_ON_ERROR);

        $request = Request::create($uri, $tool->method, server: $server, content: $content);
        $request->attributes->set(TrackApiTraffic::ALREADY_COUNTED, true);

        return $request;
    }

    // Laravel's boolean rule takes 1/0, not the strings true/false a query string would carry.
    private static function queryValue(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => array_map(self::queryValue(...), $value),
            default => $value,
        };
    }

    private function dispatch(Request $request, User $user): HttpResponse
    {
        $outer = $this->app->make('request');
        $auth = $this->app->make('auth');
        $defaultGuard = $auth->getDefaultDriver();
        $guard = $auth->guard('sanctum');

        $guard->setUser($user);

        try {
            return $this->kernel->handle($request);
        } finally {
            $guard->forgetUser();
            $auth->shouldUse($defaultGuard);
            $this->app->instance('request', $outer);
            Facade::clearResolvedInstance('request');
        }
    }

    private function result(HttpResponse $response): Response|ResponseFactory
    {
        $status = $response->getStatusCode();

        if ($status >= HttpResponse::HTTP_INTERNAL_SERVER_ERROR) {
            return Response::error(self::SERVER_ERROR);
        }

        $body = json_decode((string) $response->getContent(), true);

        if (!is_array($body)) {
            return Response::error($status >= HttpResponse::HTTP_BAD_REQUEST ? self::CLIENT_ERROR : self::SERVER_ERROR);
        }

        if (!$response->isSuccessful()) {
            $error = ['message' => is_string($body['message'] ?? null) ? $body['message'] : self::CLIENT_ERROR];
            if (isset($body['errors'])) {
                $error['errors'] = $body['errors'];
            }

            return Response::error(json_encode($error, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        $result = ['data' => $body['data'] ?? null];
        if (isset($body['meta'])) {
            $result['meta'] = $body['meta'];
        }

        return Response::structured($this->fit($result));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function fit(array $result): array
    {
        // Every step keeps the shape, so a truncated result still matches the tool's output schema.
        $max = (int) config('mcp.max_response_bytes');

        if (self::size($result) <= $max) {
            return $result;
        }

        $result['meta'] = [...(array) ($result['meta'] ?? []), 'truncated' => self::TRUNCATED_NOTE];
        $data = $result['data'];
        $fits = fn (mixed $data) => self::size([...$result, 'data' => $data]) <= $max;

        if (is_array($data) && array_is_list($data) && $data !== []) {
            $count = self::largest(1, count($data), fn (int $count) => $fits(array_slice($data, 0, $count)));
            $data = array_slice($data, 0, max($count, 1));
            if ($count > 0) {
                return [...$result, 'data' => $data];
            }
        }

        $longest = self::longestString($data);
        $stringCap = self::largest(0, $longest, fn (int $cap) => $fits(self::shorten($data, $cap, PHP_INT_MAX)));
        if ($stringCap >= 0) {
            return [...$result, 'data' => self::shorten($data, $stringCap, PHP_INT_MAX)];
        }

        $listCap = self::largest(0, self::longestList($data), fn (int $cap) => $fits(self::shorten($data, 0, $cap)));
        if ($listCap >= 0) {
            return [...$result, 'data' => self::shorten($data, 0, $listCap)];
        }

        return [...$result, 'data' => null];
    }

    /**
     * @param  callable(int): bool  $passes
     */
    private static function largest(int $low, int $high, callable $passes): int
    {
        // Binary search: $passes must be monotonic. Returns $low - 1 when nothing passes.
        $found = $low - 1;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            if ($passes($middle)) {
                $found = $middle;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $found;
    }

    private static function shorten(mixed $value, int $stringCap, int $listCap): mixed
    {
        if (is_string($value)) {
            return mb_strlen($value) > $stringCap ? mb_substr($value, 0, $stringCap) . '…' : $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $value = array_slice($value, 0, $listCap);
        }

        return array_map(fn (mixed $item) => self::shorten($item, $stringCap, $listCap), $value);
    }

    private static function longestString(mixed $value): int
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_array($value) => max([0, ...array_map(self::longestString(...), array_values($value))]),
            default => 0,
        };
    }

    private static function longestList(mixed $value): int
    {
        if (!is_array($value)) {
            return 0;
        }

        $nested = max([0, ...array_map(self::longestList(...), array_values($value))]);

        return array_is_list($value) ? max(count($value), $nested) : $nested;
    }

    /** @param  array<string, mixed>  $result */
    private static function size(array $result): int
    {
        return strlen(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
