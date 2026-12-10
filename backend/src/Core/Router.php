<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Middleware\MethodGuard;
use RuntimeException;

/**
 * Enrutador de acciones con restricción de verbos HTTP, middlewares y resolución vía Container.
 */
final class Router
{
    /**
     * @var array<string, array{
     *     handler: callable|array{0: class-string, 1: string},
     *     methods: string[],
     *     middlewares: array<int, callable|object|class-string>
     * }>
     */
    private array $routes = [];

    public function __construct(private ?Container $container = null)
    {
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param string[] $methods Verbos HTTP permitidos (por defecto ['POST']).
     * @param array<int, callable|object|class-string> $middlewares Middlewares ejecutados antes del handler.
     */
    public function register(string $action, callable|array $handler, array $methods = ['POST'], array $middlewares = []): self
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
     * @param array<string, callable|array{0: class-string, 1: string}> $routes
     * @param string[] $methods
     * @param array<int, callable|object|class-string> $middlewares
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
            if (is_string($middleware)) {
                if ($this->container === null) {
                    throw new RuntimeException("Container requerido para resolver middleware: {$middleware}");
                }
                $middleware = $this->container->get($middleware);
            }

            if (is_object($middleware) && method_exists($middleware, 'handle')) {
                $middleware->handle($request);
            } elseif (is_callable($middleware)) {
                $middleware($request);
            }
        }

        $handler = $route['handler'];
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1])) {
            if ($this->container === null) {
                throw new RuntimeException("Container requerido para resolver controlador: {$handler[0]}");
            }
            $controller = $this->container->get($handler[0]);
            $method     = $handler[1];
            return $controller->{$method}($request);
        }

        if (!is_callable($handler)) {
            throw new RuntimeException("Handler no invocable para la acción: {$action}");
        }

        $params = $requestOrParams instanceof Request ? $requestOrParams->all() : $requestOrParams;
        return $handler($params, $request);
    }
}
