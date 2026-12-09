<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Response;
use App\Domain\Enum\Role;
use App\Models\User;
use RuntimeException;

/**
 * Servicio instanciable de autenticación, manejo de sesión, hashes, roles y tokens de recuperación.
 */
class AuthService
{
    private Config $config;

    public function __construct(private MailerService $mailer, ?Config $config = null)
    {
        $this->config = $config ?? Config::fromEnv();
    }

    public function currentUser(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public function needAuth(): array
    {
        $user = $this->currentUser();
        if (!$user) {
            Response::error('Debes iniciar sesión', 401);
        }
        return $user;
    }

    public function needAdmin(): array
    {
        $user = $this->needAuth();
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            Response::error('Solo para administradores', 403);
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
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($user['contrasena_hash']);
        $_SESSION['user'] = $user;
        return $user;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function login(string $correo, string $password): array
    {
        $user = User::findForLogin($correo);
        if (!$user) {
            Response::error('Correo o contraseña incorrectos', 401);
        }

        $ok = $this->verifyPassword($password, (string) $user['contrasena_hash']);
        // Usuarios de ejemplo del .sql (hash falso): la primera vez entran con 123456
        // y se les guarda un hash real automáticamente. No hace falta ningún script.
        if (!$ok && strpos((string) $user['contrasena_hash'], '$2y$10$hashEjemplo') === 0 && $password === '123456') {
            User::updatePasswordHash((int) $user['id_usuario'], $this->hashPassword('123456'));
            $ok = true;
        }

        if (!$ok) {
            Response::error('Correo o contraseña incorrectos', 401);
        }

        return $this->setSessionUser($user);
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
            Response::error('Completa nombre, apellido y correo');
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            Response::error('Correo no válido');
        }
        if (mb_strlen($telefono) > 20 || mb_strlen($direccion) > 255) {
            Response::error('Teléfono o dirección demasiado largos');
        }
        foreach ([$pais, $ciudad, $barrio] as $parte) {
            if (mb_strlen($parte) > 100) {
                Response::error('País, ciudad o barrio demasiado largos');
            }
        }
        if (strlen($password) < 6) {
            Response::error('La contraseña debe tener al menos 6 caracteres');
        }
        if ($terminos !== '1') {
            Response::error('Debes aceptar los términos y condiciones para crear tu cuenta');
        }

        $id = User::register([
            'nombre'          => $nombre,
            'apellido'        => $apellido,
            'correo'          => $correo,
            'contrasena_hash' => $this->hashPassword($password),
            'telefono'        => $telefono,
            'direccion'       => $direccion,
            'pais'            => $pais,
            'ciudad'          => $ciudad,
            'barrio'          => $barrio,
        ]);

        // El rol siempre es CLIENTE (lo fija el procedimiento, nunca el formulario)
        return $this->setSessionUser([
            'id_usuario' => $id,
            'nombre'     => $nombre,
            'apellido'   => $apellido,
            'correo'     => $correo,
            'rol'        => Role::Cliente->value,
        ]);
    }

    public function requestRecovery(string $correo): void
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 120) {
            Response::error('Correo no válido');
        }

        $cuenta = User::findActiveByEmail($correo);
        if ($cuenta && !$this->config->mailEnabled) {
            error_log('[solicitar_recuperacion] MAIL_ENABLED está desactivado; no se pudo enviar el enlace.');
        } elseif ($cuenta && !class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            error_log('[solicitar_recuperacion] PHPMailer no está instalado; ejecuta composer install.');
        } elseif ($cuenta) {
            $userId = (int) $cuenta['id_usuario'];
            User::pruneRecoveryTokens($userId);

            if (User::countRecentRecoveryTokens($userId) < 3) {
                $generated = $this->generateToken();
                User::createRecoveryToken($userId, $generated['hash']);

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
                if (!$this->mailer->sendPasswordRecovery($correo, (string) $cuenta['nombre'], $url)) {
                    User::markRecoveryTokenUsedByHash($generated['hash']);
                }
            }
        }
    }

    public function completeRecovery(string $token, string $newPassword): void
    {
        if (!$this->isValidTokenFormat($token, true)) {
            Response::error('El enlace de recuperación no es válido o ya venció');
        }
        if (strlen($newPassword) < 6) {
            Response::error('La contraseña debe tener al menos 6 caracteres');
        }

        $hash = $this->hashToken($token);
        try {
            User::transaction(function () use ($hash, $newPassword) {
                $registro = User::findValidRecoveryTokenForUpdate($hash);
                if (!$registro) {
                    throw new RuntimeException('El enlace de recuperación no es válido o ya venció');
                }
                $userId = (int) $registro['id_usuario'];
                User::updatePasswordHash($userId, $this->hashPassword($newPassword));
                User::markAllUserRecoveryTokensUsed($userId);
            });
        } catch (RuntimeException $e) {
            Response::error($e->getMessage());
        }
    }

    public function forgotPassword(string $correo): void
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 120) {
            Response::error('Correo no válido');
        }
        if (!$this->config->mailEnabled) {
            Response::error('El servicio de correo no está configurado. Contacta al administrador.', 503);
        }

        $cuenta = User::findActiveByEmail($correo);
        if ($cuenta) {
            $userId = (int) $cuenta['id_usuario'];
            $generated = $this->generateToken();
            User::replacePasswordResetToken($userId, $generated['hash']);

            $url = $this->config->appUrl . '/reset-password.php?token=' . rawurlencode($generated['token']);
            if (!$this->mailer->sendPasswordReset($correo, (string) $cuenta['nombre'], $url)) {
                User::deletePasswordResetTokenByHash($generated['hash']);
            }
        }
    }

    public function resetPassword(string $token, string $password, string $passwordConfirm): void
    {
        if (!$this->isValidTokenFormat($token, false)) {
            Response::error('El enlace no es válido o ya venció.');
        }
        if (strlen($password) < 6) {
            Response::error('La contraseña debe tener al menos 6 caracteres.');
        }
        if ($password !== $passwordConfirm) {
            Response::error('Las contraseñas no coinciden.');
        }

        $tokenHash = $this->hashToken($token);
        try {
            User::transaction(function () use ($tokenHash, $password) {
                $fila = User::findValidPasswordResetTokenForUpdate($tokenHash);
                if (!$fila) {
                    throw new RuntimeException('El enlace no es válido o ya venció.');
                }
                $uid = (int) $fila['id_usuario'];
                User::updatePasswordHash($uid, $this->hashPassword($password), true);
                User::deletePasswordResetTokensByUser($uid);
            });
        } catch (RuntimeException $e) {
            Response::error($e->getMessage());
        }
    }
}
