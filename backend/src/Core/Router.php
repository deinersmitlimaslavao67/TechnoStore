<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Enrutador de acciones con restricción de verbos HTTP.
 */
final class Router
{
    /** @var array<string, array{handler: callable, methods: string[]}> */
    private array $routes = [];

    /**
     * @param string[] $methods Verbos HTTP permitidos (por defecto ['POST']).
     */
    public function register(string $action, callable $handler, array $methods = ['POST']): self
    {
        $normalized = array_values(array_unique(array_map(
            static fn(string $m): string => strtoupper(trim($m)),
            $methods
        )));
        $this->routes[$action] = [
            'handler' => $handler,
            'methods' => $normalized ?: ['POST'],
        ];
        return $this;
    }

    /**
     * @param array<string, callable> $routes
     * @param string[] $methods
     */
    public function registerMany(array $routes, array $methods = ['POST']): self
    {
        foreach ($routes as $action => $handler) {
            $this->register((string) $action, $handler, $methods);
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

        $route = $this->routes[$action];
        $request = $requestOrParams instanceof Request ? $requestOrParams : Request::current();
        $method = $request->method();

        if (!in_array($method, $route['methods'], true)) {
            Response::error('Método HTTP no permitido', 405);
            return null;
        }

        $params = $requestOrParams instanceof Request ? $requestOrParams->all() : $requestOrParams;
        return ($route['handler'])($params, $request);
    }
}
