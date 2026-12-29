<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, keys: array<int, string>, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    /** @param array<int, callable> $middleware */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $normalized = '/' . trim($pattern, '/');
        if ($normalized === '//') {
            $normalized = '/';
        }

        $keys = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) use (&$keys): string {
            $keys[] = $m[1];
            return '([^/]+)';
        }, $normalized);

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'keys' => $keys,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /** @param array<int, callable> $middleware */
    public function get(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /** @param array<int, callable> $middleware */
    public function post(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /** @param array<int, callable> $middleware */
    public function put(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    /** @param array<int, callable> $middleware */
    public function patch(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middleware);
    }

    /** @param array<int, callable> $middleware */
    public function delete(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method();

        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $methodMatched = false;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) === 1) {
                $methodMatched = true;
                if ($route['method'] !== $method) {
                    continue;
                }
                $params = [];
                foreach ($route['keys'] as $i => $key) {
                    $params[$key] = rawurldecode($matches[$i + 1] ?? '');
                }
                $request->setParams($params);

                foreach ($route['middleware'] as $mw) {
                    $mw($request);
                }

                ($route['handler'])($request);
                return;
            }
        }

        if ($methodMatched) {
            Response::error('Method not allowed for this endpoint.', 405);
        }

        Response::error('API endpoint not found.', 404);
    }
}
