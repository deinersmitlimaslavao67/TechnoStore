<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Middleware\CsrfMiddleware;
use App\Core\Middleware\MethodGuard;
use App\Core\Middleware\SessionGuard;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\SessionInterface;
use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Repository\Contract\UserRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class SecurityMiddlewaresTest extends TestCase
{
    public function testMethodGuardAllowsValidVerbAndRejectsInvalid(): void
    {
        MethodGuard::assert(new Request('GET'), ['GET']);
        MethodGuard::assert(new Request('POST'), ['POST', 'PUT']);
        self::assertTrue(true);

        $this->expectException(DomainException::class);
        MethodGuard::assert(new Request('GET'), ['POST']);
    }

    public function testCsrfMiddlewareValidatesTokenFromHeader(): void
    {
        $session = new class () implements SessionInterface {
            public ?array $user = null;
            public array $bag = [];
            public function getUser(): ?array { return $this->user; }
            public function setUser(array $user): void { $this->user = $user; }
            public function updateUser(array $fields): void {}
            public function clear(): void { $this->user = null; $this->bag = []; }
            public function regenerate(): void {}
            public function get(string $key, mixed $default = null): mixed { return $this->bag[$key] ?? $default; }
            public function set(string $key, mixed $value): void { $this->bag[$key] = $value; }
        };

        $csrf = new CsrfMiddleware($session);
        $token = $csrf->token();
        self::assertNotEmpty($token);

        $csrf->handle(new Request('POST', [], [], [], [], ['X-CSRF-Token' => $token]));

        $this->expectException(ForbiddenException::class);
        $csrf->handle(new Request('POST', [], [], [], [], ['X-CSRF-Token' => 'invalid-token']));
    }

    public function testSessionGuardRevalidatesActiveUserAndClearsDeletedUser(): void
    {
        $activeUser = new User('Ana', 'Lopez', 'ana@test.com', Role::Cliente, 5);
        $repo = new class ($activeUser) implements UserRepositoryInterface {
            public bool $active = true;
            public function __construct(private User $u) {}
            public function findForLogin(string $correo): ?User { return null; }
            public function findActiveByEmail(string $correo): ?User { return null; }
            public function findProfileById(int $userId): ?User { return null; }
            public function findActiveById(int $userId): ?User { return ($this->active && $userId === $this->u->id) ? $this->u : null; }
            public function existsActive(int $userId): bool { return $this->active && $userId === $this->u->id; }
            public function getPasswordHashById(int $userId): string { return ''; }
            public function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void {}
            public function register(User $user, string $passwordHash): User { return $user; }
            public function updateProfile(int $userId, array $profileData): void {}
            public function listActive(): array { return []; }
            public function changeRole(int $userId, string $role): void {}
            public function softDelete(int $userId): void {}
            public function listDeleted(): array { return []; }
            public function restore(int $userId): bool { return true; }
        };

        $session = new class () implements SessionInterface {
            public ?array $user = ['id_usuario' => 5, 'nombre' => 'Ana', 'rol' => 'Cliente'];
            public array $bag = [];
            public function getUser(): ?array { return $this->user; }
            public function setUser(array $user): void { $this->user = $user; }
            public function updateUser(array $fields): void { $this->user = array_merge($this->user ?? [], $fields); }
            public function clear(): void { $this->user = null; $this->bag = []; }
            public function regenerate(): void {}
            public function get(string $key, mixed $default = null): mixed { return $this->bag[$key] ?? $default; }
            public function set(string $key, mixed $value): void { $this->bag[$key] = $value; }
        };

        $guard = new SessionGuard($repo, $session);
        self::assertSame(5, $guard->requireActiveUser()->id);

        $repo->active = false;
        self::assertNull($guard->revalidate());
        self::assertNull($session->getUser());
    }

    public function testRateLimiterBlocksAfterMaxAttemptsAndClears(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'technostore_rl_test_' . bin2hex(random_bytes(4));
        $limiter = new RateLimiter($tmpDir);

        try {
            $limiter->hit('login', '10.0.0.1', 'u@test.com', 2, 60);
            $limiter->hit('login', '10.0.0.1', 'u@test.com', 2, 60);

            $blocked = false;
            try {
                $limiter->hit('login', '10.0.0.1', 'u@test.com', 2, 60);
            } catch (DomainException $e) {
                $blocked = ($e->getHttpStatus() === 429);
            }
            self::assertTrue($blocked);

            $limiter->clear('login', '10.0.0.1', 'u@test.com');
            $limiter->hit('login', '10.0.0.1', 'u@test.com', 2, 60);
            self::assertTrue(true);
        } finally {
            foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }
}
