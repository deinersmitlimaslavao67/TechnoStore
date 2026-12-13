<?php

declare(strict_types=1);

namespace Tests;

use App\Core\ClientContext;
use App\Core\NullRateLimiter;
use App\Core\RateLimiterInterface;
use App\Core\SessionInterface;
use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Repository\Contract\UserRepositoryInterface;
use App\Services\AuthService;
use App\Services\Contract\PasswordHasherInterface;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private function createAuth(User $storedUser, ?RateLimiterInterface $limiter = null): array
    {
        $users = new class ($storedUser) implements UserRepositoryInterface {
            public function __construct(private User $u) {}
            public function findForLogin(string $correo): ?User { return strtolower($correo) === strtolower($this->u->correo) ? $this->u : null; }
            public function findActiveByEmail(string $correo): ?User { return $this->findForLogin($correo); }
            public function findProfileById(int $userId): ?User { return $userId === $this->u->id ? $this->u : null; }
            public function findActiveById(int $userId): ?User { return $userId === $this->u->id ? $this->u : null; }
            public function existsActive(int $userId): bool { return $userId === $this->u->id; }
            public function getPasswordHashById(int $userId): string { return (string) $this->u->contrasenaHash; }
            public function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void {}
            public function register(User $user, string $passwordHash): User { return $user; }
            public function updateProfile(int $userId, array $profileData): void {}
            public function listActive(): array { return [$this->u]; }
            public function changeRole(int $userId, string $role): void {}
            public function softDelete(int $userId): void {}
            public function listDeleted(): array { return []; }
            public function restore(int $userId): bool { return true; }
        };

        $hasher = new class () implements PasswordHasherInterface {
            public function hash(string $password): string { return 'hashed:' . $password; }
            public function verify(string $password, string $hash): bool { return $hash === 'hashed:' . $password; }
        };

        $session = new class () implements SessionInterface {
            public ?array $user = null;
            public array $bag = [];
            public function getUser(): ?array { return $this->user; }
            public function setUser(array $user): void { $this->user = $user; }
            public function updateUser(array $fields): void { $this->user = array_merge($this->user ?? [], $fields); }
            public function clear(): void { $this->user = null; $this->bag = []; }
            public function regenerate(): void {}
            public function get(string $key, mixed $default = null): mixed { return $this->bag[$key] ?? $default; }
            public function set(string $key, mixed $value): void { $this->bag[$key] = $value; }
        };

        return [new AuthService($users, $hasher, $session, $limiter ?? new NullRateLimiter(), new ClientContext('127.0.0.1')), $session];
    }

    public function testLoginSucceedsAndStoresSessionWithoutPasswordHash(): void
    {
        $user = new User('Ana', 'Lopez', 'ana@test.com', Role::Cliente, 1, null, null, null, null, null, 'hashed:secret123');
        [$auth, $session] = $this->createAuth($user);

        $logged = $auth->login('ana@test.com', 'secret123');
        self::assertSame('Ana', $logged['nombre']);
        self::assertArrayNotHasKey('contrasena_hash', $logged);
        self::assertNotNull($session->getUser());

        $auth->logout();
        self::assertNull($session->getUser());
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $user = new User('Ana', 'Lopez', 'ana@test.com', Role::Cliente, 1, null, null, null, null, null, 'hashed:secret123');
        [$auth] = $this->createAuth($user);

        $this->expectException(DomainException::class);
        $auth->login('ana@test.com', 'wrongpass');
    }

    public function testNeedAdminRejectsRegularClient(): void
    {
        $user = new User('Ana', 'Lopez', 'ana@test.com', Role::Cliente, 1, null, null, null, null, null, 'hashed:secret123');
        [$auth] = $this->createAuth($user);
        $auth->login('ana@test.com', 'secret123');

        $this->expectException(ForbiddenException::class);
        $auth->needAdmin();
    }

    public function testLoginRespectsInMemoryRateLimiterWithoutTouchingDisk(): void
    {
        $user = new User('Ana', 'Lopez', 'ana@test.com', Role::Cliente, 1, null, null, null, null, null, 'hashed:secret123');
        $inMemoryLimiter = new class () implements RateLimiterInterface {
            private int $attempts = 0;
            public function hit(string $scope, string $ip, string $email, int $maxAttempts = 5, int $windowSeconds = 300): void
            {
                $this->attempts++;
                if ($this->attempts > 2) {
                    throw new DomainException('Demasiados intentos', 429);
                }
            }
            public function clear(string $scope, string $ip, string $email): void {}
        };

        [$auth] = $this->createAuth($user, $inMemoryLimiter);

        for ($i = 0; $i < 2; $i++) {
            try {
                $auth->login('ana@test.com', 'bad');
            } catch (DomainException) {
            }
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Demasiados intentos');
        $auth->login('ana@test.com', 'secret123');
    }
}
