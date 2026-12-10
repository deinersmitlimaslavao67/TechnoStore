<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Middleware\MethodGuard;

/**
 * Enrutador de acciones con restricción de verbos HTTP y ejecución de middlewares.
 */
final class Router
{
    /** @var array<string, array{handler: callable, methods: string[], middlewares: array<int, callable|object>}> */
    private array $routes = [];

    /**
     * @param string[] $methods Verbos HTTP permitidos (por defecto ['POST']).
     * @param array<int, callable|object> $middlewares Middlewares ejecutados antes del handler.
     */
    public function register(string $action, callable $handler, array $methods = ['POST'], array $middlewares = []): self
    {
        $normalized = array_values(array_unique(array_map(
            static fn(string $m): string => strtoupper(trim($m)),
            $methods
        )));
        $this->routes[$action] = [
            'handler'     => $handler,
            'methods'     => $normalized ?: ['POST'],
            'middlewares' => $middlewares,
        ];
        return $this;
    }

    /**
     * @param array<string, callable> $routes
     * @param string[] $methods
     * @param array<int, callable|object> $middlewares
     */
    public function registerMany(array $routes, array $methods = ['POST'], array $middlewares = []): self
    {
        foreach ($routes as $action => $handler) {
            $this->register((string) $action, $handler, $methods, $middlewares);
        }
        return $this;
    }

    public function has(string $action): bool
    {
        return isset($this->routes[$action]);
    }

    /**
     * @return string[]
     */
    public function allowedMethods(string $action): array
    {
        return $this->routes[$action]['methods'] ?? [];
    }

    /**
     * @return string[]
     */
    public function actions(): array
    {
        return array_keys($this->routes);
    }

    public function dispatch(string $action, array|Request $requestOrParams = []): mixed
    {
        if (!isset($this->routes[$action])) {
            Response::error('Acción no válida', 404);
            return null;
        }

        $route   = $this->routes[$action];
        $request = $requestOrParams instanceof Request ? $requestOrParams : Request::current();

        MethodGuard::assert($request, $route['methods']);

        foreach ($route['middlewares'] as $middleware) {
            if (is_object($middleware) && method_exists($middleware, 'handle')) {
                $middleware->handle($request);
            } elseif (is_callable($middleware)) {
                $middleware($request);
            }
        }

        $params = $requestOrParams instanceof Request ? $requestOrParams->all() : $requestOrParams;
        return ($route['handler'])($params, $request);
    }
}
