<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\NotificationServiceInterface;
use App\Services\Contract\PasswordHasherInterface;

use App\Core\ClientContext;
use App\Core\Config;
use App\Core\RateLimiterInterface;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Pdo\PasswordResetTokenRepository;
use App\Repository\Pdo\TransactionManager;

/**
 * Servicio único de recuperación y restablecimiento de contraseña.
 */
class PasswordResetService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordResetTokenRepository $tokens,
        private PasswordHasherInterface $hasher,
        private NotificationServiceInterface $mailer,
        private TransactionManager $transactions,
        private Config $config,
        private RateLimiterInterface $rateLimiter,
        private ClientContext $clientContext
    ) {
    }

    public function requestReset(string $correo): void
    {
        $this->rateLimiter->hit('password_reset', $this->clientContext->ip(), $correo);

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 120) {
            throw new ValidationException('Correo no válido');
        }
        if (!$this->config->mailEnabled) {
            throw new DomainException('El servicio de correo no está configurado. Contacta al administrador.', 503);
        }

        $cuenta = $this->users->findActiveByEmail($correo);
        if ($cuenta) {
            $userId    = (int) $cuenta->id;
            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $this->tokens->replaceToken($userId, $tokenHash);

            $url = $this->config->appUrl . '/frontend/reset-password.php?token=' . rawurlencode($token);
            if (!$this->mailer->sendPasswordReset($correo, $cuenta->nombre, $url)) {
                $this->tokens->deleteByHash($tokenHash);
            }
        }
    }

    public function resetPassword(string $token, string $password, string $passwordConfirm): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw new ValidationException('El enlace no es válido o ya venció.');
        }
        if (strlen($password) < 6) {
            throw new ValidationException('La contraseña debe tener al menos 6 caracteres.');
        }
        if ($password !== $passwordConfirm) {
            throw new ValidationException('Las contraseñas no coinciden.');
        }

        $tokenHash = hash('sha256', $token);
        $this->transactions->transaction(function () use ($tokenHash, $password): void {
            $fila = $this->tokens->findValidForUpdate($tokenHash);
            if (!$fila) {
                throw new ValidationException('El enlace no es válido o ya venció.');
            }
            $this->users->updatePasswordHash($fila->userId, $this->hasher->hash($password), true);
            $this->tokens->deleteByUser($fila->userId);
        });
    }
}
