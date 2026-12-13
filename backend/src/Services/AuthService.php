<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\PasswordHasherInterface;

use App\Core\ClientContext;
use App\Core\Middleware\SessionGuard;
use App\Core\RateLimiterInterface;
use App\Core\SessionInterface;
use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;

/**
 * Servicio instanciable de autenticación, manejo de sesión, revalidación y roles.
 */
class AuthService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasherInterface $hasher,
        private SessionInterface $session,
        private RateLimiterInterface $rateLimiter,
        private ClientContext $clientContext,
        private ?SessionGuard $sessionGuard = null
    ) {
    }

    public function currentUser(): ?array
    {
        if ($this->sessionGuard !== null) {
            $active = $this->sessionGuard->revalidate();
            return $active?->toSessionArray();
        }

        return $this->session->getUser();
    }

    public function needAuth(): array
    {
        if ($this->sessionGuard !== null) {
            return $this->sessionGuard->requireActiveUser()->toSessionArray();
        }

        $user = $this->session->getUser();
        if (!$user) {
            throw new DomainException('Debes iniciar sesión', 401);
        }
        return $user;
    }

    public function needAdmin(): array
    {
        $user = $this->needAuth();
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            throw new ForbiddenException('Solo para administradores');
        }
        return $user;
    }

    public function setSessionUser(array $user): array
    {
        unset($user['contrasena_hash']);
        $this->session->setUser($user);
        return $user;
    }

    public function logout(): void
    {
        $this->session->clear();
    }

    public function login(string $correo, string $password): array
    {
        $ip = $this->clientContext->ip();
        $this->rateLimiter->hit('login', $ip, $correo);

        $user = $this->users->findForLogin($correo);
        if (!$user || $user->contrasenaHash === null || !$this->hasher->verify($password, $user->contrasenaHash)) {
            throw new DomainException('Correo o contraseña incorrectos', 401);
        }

        $this->rateLimiter->clear('login', $ip, $correo);
        return $this->setSessionUser($user->toSessionArray());
    }

    public function register(array $data): array
    {
        $nombre    = $data['nombre'] ?? '';
        $apellido  = $data['apellido'] ?? '';
        $correo    = $data['correo'] ?? '';
        $telefono  = $data['telefono'] ?? '';
        $direccion = $data['direccion'] ?? '';
        $pais      = $data['pais'] ?? '';
        $ciudad    = $data['ciudad'] ?? '';
        $barrio    = $data['barrio'] ?? '';
        $password  = $data['password'] ?? '';
        $terminos  = $data['terminos'] ?? '';

        if ($nombre === '' || $apellido === '' || $correo === '') {
            throw new ValidationException('Completa nombre, apellido y correo');
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Correo no válido');
        }
        if (mb_strlen($telefono) > 20 || mb_strlen($direccion) > 255) {
            throw new ValidationException('Teléfono o dirección demasiado largos');
        }
        foreach ([$pais, $ciudad, $barrio] as $parte) {
            if (mb_strlen($parte) > 100) {
                throw new ValidationException('País, ciudad o barrio demasiado largos');
            }
        }
        if (strlen($password) < 6) {
            throw new ValidationException('La contraseña debe tener al menos 6 caracteres');
        }
        if ($terminos !== '1') {
            throw new ValidationException('Debes aceptar los términos y condiciones para crear tu cuenta');
        }

        $newUser = new User(
            nombre: $nombre,
            apellido: $apellido,
            correo: $correo,
            rol: Role::Cliente,
            telefono: $telefono ?: null,
            pais: $pais ?: null,
            ciudad: $ciudad ?: null,
            barrio: $barrio ?: null,
            direccion: $direccion ?: null
        );

        $created = $this->users->register($newUser, $this->hasher->hash($password));

        return $this->setSessionUser($created->toSessionArray());
    }
}
