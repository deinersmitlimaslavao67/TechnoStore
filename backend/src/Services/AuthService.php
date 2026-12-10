<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Request;
use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Pdo\PasswordResetTokenRepository;
use App\Repository\Pdo\TransactionManager;

/**
 * Servicio instanciable de autenticación, manejo de sesión, hashes, roles y tokens de recuperación.
 */
class AuthService
{
    private Config $config;

    public function __construct(
        private MailerService $mailer,
        private UserRepositoryInterface $users,
        private PasswordResetTokenRepository $tokens,
        private TransactionManager $transactions,
        ?Config $config = null
    ) {
        $this->config = $config ?? Config::fromEnv();
    }

    public function currentUser(): ?array
    {
        return Request::current()->user();
    }

    public function needAuth(): array
    {
        $user = $this->currentUser();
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

    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function generateToken(): array
    {
        $token = bin2hex(random_bytes(32));
        return [
            'token' => $token,
            'hash'  => $this->hashToken($token),
        ];
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isValidTokenFormat(string $token, bool $caseInsensitive = false): bool
    {
        $pattern = $caseInsensitive ? '/^[a-f0-9]{64}$/i' : '/^[a-f0-9]{64}$/';
        return preg_match($pattern, $token) === 1;
    }

    public function setSessionUser(array $user): array
    {
        unset($user['contrasena_hash']);
        Request::current()->setUser($user);
        return $user;
    }

    public function logout(): void
    {
        Request::current()->clearSession();
    }

    public function login(string $correo, string $password): array
    {
        $user = $this->users->findForLogin($correo);
        if (!$user) {
            throw new DomainException('Correo o contraseña incorrectos', 401);
        }

        $ok = $user->verifyPassword($password);
        // Usuarios de ejemplo del .sql (hash falso): la primera vez entran con 123456
        // y se les guarda un hash real automáticamente. No hace falta ningún script.
        if (!$ok && $user->usesLegacyExampleHash($password)) {
            $this->users->updatePasswordHash((int) $user->id, $this->hashPassword('123456'));
            $ok = true;
        }

        if (!$ok) {
            throw new DomainException('Correo o contraseña incorrectos', 401);
        }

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

        $created = $this->users->register($newUser, $this->hashPassword($password));

        return $this->setSessionUser($created->toSessionArray());
    }

    public function requestRecovery(string $correo): void
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 120) {
            throw new ValidationException('Correo no válido');
        }

        $cuenta = $this->users->findActiveByEmail($correo);
        if ($cuenta && !$this->config->mailEnabled) {
            error_log('[solicitar_recuperacion] MAIL_ENABLED está desactivado; no se pudo enviar el enlace.');
        } elseif ($cuenta && !class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            error_log('[solicitar_recuperacion] PHPMailer no está instalado; ejecuta composer install.');
        } elseif ($cuenta) {
            $userId = (int) $cuenta->id;
            $this->tokens->pruneRecoveryTokens($userId);

            if ($this->tokens->countRecentRecoveryTokens($userId) < 3) {
                $generated = $this->generateToken();
                $this->tokens->createRecoveryToken($userId, $generated['hash']);

                $urlBase = $this->config->appUrl;
                if ($urlBase === '') {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
                    $port = (int) ($_SERVER['SERVER_PORT'] ?? ($scheme === 'https' ? 443 : 80));
                    $portPart = in_array($port, [80, 443], true) ? '' : ':' . $port;
                    $path = dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/TechnoStore/backend/endpoints/api.php'));
                    $urlBase = $scheme . '://' . $host . $portPart . rtrim($path, '/');
                }

                $url = $urlBase . '/recuperar_contrasena.php?token=' . rawurlencode($generated['token']);
                if (!$this->mailer->sendPasswordRecovery($correo, $cuenta->nombre, $url)) {
                    $this->tokens->markRecoveryTokenUsedByHash($generated['hash']);
                }
            }
        }
    }

    public function completeRecovery(string $token, string $newPassword): void
    {
        if (!$this->isValidTokenFormat($token, true)) {
            throw new ValidationException('El enlace de recuperación no es válido o ya venció');
        }
        if (strlen($newPassword) < 6) {
            throw new ValidationException('La contraseña debe tener al menos 6 caracteres');
        }

        $hash = $this->hashToken($token);
        $this->transactions->transaction(function () use ($hash, $newPassword): void {
            $registro = $this->tokens->findValidRecoveryTokenForUpdate($hash);
            if (!$registro) {
                throw new ValidationException('El enlace de recuperación no es válido o ya venció');
            }
            $this->users->updatePasswordHash($registro->userId, $this->hashPassword($newPassword));
            $this->tokens->markAllUserRecoveryTokensUsed($registro->userId);
        });
    }

    public function forgotPassword(string $correo): void
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 120) {
            throw new ValidationException('Correo no válido');
        }
        if (!$this->config->mailEnabled) {
            throw new DomainException('El servicio de correo no está configurado. Contacta al administrador.', 503);
        }

        $cuenta = $this->users->findActiveByEmail($correo);
        if ($cuenta) {
            $userId = (int) $cuenta->id;
            $generated = $this->generateToken();
            $this->tokens->replacePasswordResetToken($userId, $generated['hash']);

            $url = $this->config->appUrl . '/reset-password.php?token=' . rawurlencode($generated['token']);
            if (!$this->mailer->sendPasswordReset($correo, $cuenta->nombre, $url)) {
                $this->tokens->deletePasswordResetTokenByHash($generated['hash']);
            }
        }
    }

    public function resetPassword(string $token, string $password, string $passwordConfirm): void
    {
        if (!$this->isValidTokenFormat($token, false)) {
            throw new ValidationException('El enlace no es válido o ya venció.');
        }
        if (strlen($password) < 6) {
            throw new ValidationException('La contraseña debe tener al menos 6 caracteres.');
        }
        if ($password !== $passwordConfirm) {
            throw new ValidationException('Las contraseñas no coinciden.');
        }

        $tokenHash = $this->hashToken($token);
        $this->transactions->transaction(function () use ($tokenHash, $password): void {
            $fila = $this->tokens->findValidPasswordResetTokenForUpdate($tokenHash);
            if (!$fila) {
                throw new ValidationException('El enlace no es válido o ya venció.');
            }
            $this->users->updatePasswordHash($fila->userId, $this->hashPassword($password), true);
            $this->tokens->deletePasswordResetTokensByUser($fila->userId);
        });
    }
}
