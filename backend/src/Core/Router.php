<?php

namespace App\Core;

/**
 * Enrutador de acciones para los endpoints de la API.
 */
final class Router
{
    /** @var array<string, callable> */
    private array $routes = [];

    public function register(string $action, callable $handler): self
    {
        $this->routes[$action] = $handler;
        return $this;
    }

    /**
     * @param array<string, callable> $routes
     */
    public function registerMany(array $routes): self
    {
        foreach ($routes as $action => $handler) {
            $this->register((string) $action, $handler);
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
    public function actions(): array
    {
        return array_keys($this->routes);
    }

    public function dispatch(string $action, array $params = []): mixed
    {
        if (!isset($this->routes[$action])) {
            Response::error('Acción no válida', 404);
        }

        return ($this->routes[$action])($params);
    }
}
