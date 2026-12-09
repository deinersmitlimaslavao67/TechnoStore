<?php

namespace App\Models;

use App\Core\Database;
use App\Domain\Enum\Role;
use PDO;
use RuntimeException;

/**
 * Entidad Usuario y acceso a datos relacionados con autenticación y recuperación.
 */
class User
{
    public ?int $id_usuario = null;
    public string $nombre = '';
    public string $apellido = '';
    public string $correo = '';
    public string $rol;
    public ?string $telefono = null;
    public ?string $direccion = null;
    public ?string $pais = null;
    public ?string $ciudad = null;
    public ?string $barrio = null;
    public ?string $contrasena_hash = null;

    public function __construct(array $data = [])
    {
        if (isset($data['id_usuario'])) {
            $this->id_usuario = (int) $data['id_usuario'];
        }
        $this->nombre = (string) ($data['nombre'] ?? '');
        $this->apellido = (string) ($data['apellido'] ?? '');
        $this->correo = (string) ($data['correo'] ?? '');
        $this->rol = (string) ($data['rol'] ?? Role::Cliente->value);
        $this->telefono = $data['telefono'] ?? null;
        $this->direccion = $data['direccion'] ?? null;
        $this->pais = $data['pais'] ?? null;
        $this->ciudad = $data['ciudad'] ?? null;
        $this->barrio = $data['barrio'] ?? null;
        $this->contrasena_hash = $data['contrasena_hash'] ?? null;
    }

    public function toSessionArray(): array
    {
        return [
            'id_usuario' => $this->id_usuario,
            'nombre'     => $this->nombre,
            'apellido'   => $this->apellido,
            'correo'     => $this->correo,
            'rol'        => $this->rol,
        ];
    }

    private static function pdo(): PDO
    {
        $pdo = Database::getConnection();
        if (!($pdo instanceof PDO)) {
            throw new RuntimeException('No hay conexión disponible con la base de datos.');
        }
        return $pdo;
    }

    private static function query(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function findForLogin(string $correo): ?array
    {
        return self::query('CALL sp_login_usuario(?)', [$correo])[0] ?? null;
    }

    public static function findActiveByEmail(string $correo): ?array
    {
        return self::query(
            'SELECT id_usuario, nombre FROM usuario WHERE correo = ? AND activo = TRUE LIMIT 1',
            [$correo]
        )[0] ?? null;
    }

    public static function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void
    {
        $sql = $requireActive
            ? 'UPDATE usuario SET contrasena_hash = ? WHERE id_usuario = ? AND activo = TRUE'
            : 'UPDATE usuario SET contrasena_hash = ? WHERE id_usuario = ?';
        self::query($sql, [$hash, $userId]);
    }

    public static function register(array $data): int
    {
        $id = (int) self::query('CALL sp_registrar_usuario(?,?,?,?,?,?)', [
            $data['nombre'],
            $data['apellido'],
            $data['correo'],
            $data['contrasena_hash'],
            $data['telefono'] ?: null,
            $data['direccion'] ?: null,
        ])[0]['id_usuario'];

        self::query(
            'UPDATE usuario SET pais = ?, ciudad = ?, barrio = ? WHERE id_usuario = ?',
            [
                $data['pais'] ?: null,
                $data['ciudad'] ?: null,
                $data['barrio'] ?: null,
                $id,
            ]
        );

        return $id;
    }

    /* ---------- Tokens de recuperación (token_recuperacion) ---------- */

    public static function pruneRecoveryTokens(int $userId): void
    {
        self::query(
            'DELETE FROM token_recuperacion
             WHERE id_usuario = ? AND (expira_en <= NOW() OR (usado_en IS NOT NULL AND usado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)))',
            [$userId]
        );
    }

    public static function countRecentRecoveryTokens(int $userId): int
    {
        return (int) (self::query(
            'SELECT COUNT(*) AS total FROM token_recuperacion
             WHERE id_usuario = ? AND creado_en >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$userId]
        )[0]['total'] ?? 0);
    }

    public static function createRecoveryToken(int $userId, string $tokenHash): void
    {
        self::query(
            'UPDATE token_recuperacion SET usado_en = NOW() WHERE id_usuario = ? AND usado_en IS NULL',
            [$userId]
        );
        self::query(
            'INSERT INTO token_recuperacion (token_hash, id_usuario, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))',
            [$tokenHash, $userId]
        );
    }

    public static function markRecoveryTokenUsedByHash(string $tokenHash): void
    {
        self::query('UPDATE token_recuperacion SET usado_en = NOW() WHERE token_hash = ?', [$tokenHash]);
    }

    public static function findValidRecoveryTokenForUpdate(string $tokenHash): ?array
    {
        return self::query(
            'SELECT t.id_usuario FROM token_recuperacion t
             JOIN usuario u ON u.id_usuario = t.id_usuario AND u.activo = TRUE
             WHERE t.token_hash = ? AND t.usado_en IS NULL AND t.expira_en > NOW() FOR UPDATE',
            [$tokenHash]
        )[0] ?? null;
    }

    public static function markAllUserRecoveryTokensUsed(int $userId): void
    {
        self::query('UPDATE token_recuperacion SET usado_en = NOW() WHERE id_usuario = ? AND usado_en IS NULL', [$userId]);
    }

    /* ---------- Tokens de restablecimiento (restablecimiento_contrasena) ---------- */

    public static function replacePasswordResetToken(int $userId, string $tokenHash): void
    {
        self::query('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
        self::query(
            'INSERT INTO restablecimiento_contrasena (token_hash, id_usuario, vence) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))',
            [$tokenHash, $userId]
        );
    }

    public static function deletePasswordResetTokenByHash(string $tokenHash): void
    {
        self::query('DELETE FROM restablecimiento_contrasena WHERE token_hash = ?', [$tokenHash]);
    }

    public static function findValidPasswordResetTokenForUpdate(string $tokenHash): ?array
    {
        return self::query(
            'SELECT r.id_usuario FROM restablecimiento_contrasena r
             JOIN usuario u ON u.id_usuario = r.id_usuario AND u.activo = TRUE
             WHERE r.token_hash = ? AND r.vence > NOW() FOR UPDATE',
            [$tokenHash]
        )[0] ?? null;
    }

    public static function deletePasswordResetTokensByUser(int $userId): void
    {
        self::query('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
    }

    /* ---------- Perfil y administración de usuarios ---------- */

    public static function findProfileById(int $userId): ?array
    {
        return self::query(
            'SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol
             FROM usuario WHERE id_usuario = ?',
            [$userId]
        )[0] ?? null;
    }

    public static function updateProfile(int $userId, array $profileData): void
    {
        self::query(
            'UPDATE usuario SET nombre = ?, apellido = ?, telefono = ?, pais = ?, ciudad = ?, barrio = ?, direccion = ? WHERE id_usuario = ?',
            [
                $profileData['nombre'],
                $profileData['apellido'],
                $profileData['telefono'],
                $profileData['pais'],
                $profileData['ciudad'],
                $profileData['barrio'],
                $profileData['direccion'],
                $userId,
            ]
        );
    }

    public static function getPasswordHashById(int $userId): string
    {
        return (string) (self::query('SELECT contrasena_hash FROM usuario WHERE id_usuario = ?', [$userId])[0]['contrasena_hash'] ?? '');
    }

    public static function listActive(): array
    {
        return self::query(
            'SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol
             FROM usuario WHERE activo = TRUE ORDER BY fecha_registro DESC, id_usuario DESC'
        );
    }

    public static function findActiveRoleById(int $userId): ?array
    {
        return self::query('SELECT rol FROM usuario WHERE id_usuario = ? AND activo = TRUE', [$userId])[0] ?? null;
    }

    public static function existsActive(int $userId): bool
    {
        return !empty(self::query('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = TRUE', [$userId]));
    }

    public static function changeRole(int $userId, string $role): void
    {
        self::query('CALL sp_cambiar_rol(?,?)', [$userId, $role]);
    }

    public static function softDelete(int $userId): void
    {
        self::query('CALL sp_eliminar_usuario(?)', [$userId]);
    }

    public static function listDeleted(): array
    {
        return self::query(
            'SELECT id_usuario, nombre, apellido, correo, telefono, rol
             FROM usuario WHERE activo = FALSE ORDER BY nombre'
        );
    }

    public static function restore(int $userId): bool
    {
        if (empty(self::query('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = FALSE', [$userId]))) {
            return false;
        }
        self::query('UPDATE usuario SET activo = TRUE WHERE id_usuario = ?', [$userId]);
        return true;
    }
}
