<?php

declare(strict_types=1);

namespace Clicktrack\Http;

final class Router
{
    /** @var array<int,array{0:string,1:string,2:callable|array}> */
    private array $routes = [];

    public function get(string $pattern, callable|array $handler): void { $this->add(['GET'], $pattern, $handler); }
    public function post(string $pattern, callable|array $handler): void { $this->add(['POST'], $pattern, $handler); }

    /** @param string[] $methods */
    public function add(array $methods, string $pattern, callable|array $handler): void
    {
        foreach ($methods as $method) $this->routes[] = [strtoupper($method), $pattern, $handler];
    }

    /**
     * Find a handler. Returns [handler, params] or null. Sets $allowed when the path
     * exists under other methods (for 405 responses).
     */
    public function match(string $method, string $path, ?array &$allowed = null): ?array
    {
        $allowed = [];
        // HEAD is answered by GET handlers.
        $lookup = $method === 'HEAD' ? ['HEAD', 'GET'] : [$method];
        foreach ($this->routes as [$routeMethod, $pattern, $handler]) {
            $regex = '#^' . preg_replace('#\\\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\\\}#', '(?P<$1>[^/]+?)', preg_quote($pattern, '#')) . '$#';
            if (!preg_match($regex, $path, $matches)) continue;
            if (!in_array($routeMethod, $lookup, true)) {
                $allowed[] = $routeMethod;
                continue;
            }
            $params = array_values(array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
            return [$handler, array_map('rawurldecode', $params)];
        }
        return null;
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method;
        if ($method === 'POST' && isset($request->post['_method'])) {
            $override = strtoupper((string) $request->post['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) $method = $override;
        }

        $found = $this->match($method, $request->path, $allowed);
        if ($found === null) {
            if ($allowed) {
                return Response::text('Method not allowed', 405)->withHeader('Allow', implode(', ', array_unique($allowed)));
            }
            throw HttpException::notFound();
        }

        [$handler, $params] = $found;
        if (is_array($handler)) {
            [$class, $action] = $handler;
            return (new $class())->{$action}($request, ...$params);
        }
        return $handler($request, ...$params);
    }
}
