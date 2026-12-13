<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Kernel HTTP único que encapsula el arranque compartido por todos los entrypoints.
 */
final class Kernel
{
    public function __construct(
        private Container $container,
        private Request $request,
        private Router $router,
        private ExceptionHandler $exceptionHandler
    ) {
    }

    public static function boot(bool $startSession = true): self
    {
        if ($startSession) {
            NativeSession::start();
        }

        $request   = Request::fromGlobals();
        $container = Container::bootstrap();
        $router    = $container->get(Router::class);
        $handler   = $container->get(ExceptionHandler::class);

        return new self($container, $request, $router, $handler);
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function request(): Request
    {
        return $this->request;
    }

    public function router(): Router
    {
        return $this->router;
    }

    /**
     * Registra rutas y despacha la acción bajo el ExceptionHandler centralizado.
     *
     * @param callable(Router, Container, Request): void $configureRoutes
     */
    public function handle(callable $configureRoutes, ?string $action = null): void
    {
        $configureRoutes($this->router, $this->container, $this->request);

        $resolvedAction = $action ?? $this->request->action();
        $this->exceptionHandler->run(
            fn() => $this->router->dispatch($resolvedAction, $this->request)
        );
    }
}
