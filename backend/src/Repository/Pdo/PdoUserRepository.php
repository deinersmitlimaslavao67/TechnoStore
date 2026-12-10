<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\User;
use App\Domain\Enum\Role;
use App\Repository\Contract\UserRepositoryInterface;
use PDO;

/**
 * Repositorio PDO para usuarios (devuelve entidades User y realiza registro atómico).
 */
class PdoUserRepository extends BaseRepository implements UserRepositoryInterface
{
    public function __construct(
        PDO $db,
        private TransactionManager $transactions
    ) {
        parent::__construct($db);
    }

    public function findForLogin(string $correo): ?User
    {
        $row = $this->fetchOne('CALL sp_login_usuario(?)', [$correo]);
        return $row ? $this->hydrate($row) : null;
    }

    public function findActiveByEmail(string $correo): ?User
    {
        $row = $this->fetchOne(
            'SELECT id_usuario, nombre, apellido, correo, rol FROM usuario WHERE correo = ? AND activo = TRUE LIMIT 1',
            [$correo]
        );
        return $row ? $this->hydrate($row) : null;
    }

    public function findProfileById(int $userId): ?User
    {
        $row = $this->fetchOne(
            'SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol
             FROM usuario WHERE id_usuario = ?',
            [$userId]
        );
        return $row ? $this->hydrate($row) : null;
    }

    public function findActiveById(int $userId): ?User
    {
        $row = $this->fetchOne(
            'SELECT id_usuario, nombre, apellido, correo, rol FROM usuario WHERE id_usuario = ? AND activo = TRUE',
            [$userId]
        );
        return $row ? $this->hydrate($row) : null;
    }

    public function existsActive(int $userId): bool
    {
        return $this->fetchOne('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = TRUE', [$userId]) !== null;
    }

    public function getPasswordHashById(int $userId): string
    {
        $row = $this->fetchOne('SELECT contrasena_hash FROM usuario WHERE id_usuario = ?', [$userId]);
        return (string) ($row['contrasena_hash'] ?? '');
    }

    public function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void
    {
        $sql = $requireActive
            ? 'UPDATE usuario SET contrasena_hash = ? WHERE id_usuario = ? AND activo = TRUE'
            : 'UPDATE usuario SET contrasena_hash = ? WHERE id_usuario = ?';
        $this->execute($sql, [$hash, $userId]);
    }

    public function register(User $user, string $passwordHash): User
    {
        return $this->transactions->transaction(function () use ($user, $passwordHash): User {
            $row = $this->fetchOne('CALL sp_registrar_usuario(?,?,?,?,?,?)', [
                $user->nombre,
                $user->apellido,
                $user->correo,
                $passwordHash,
                $user->telefono ?: null,
                $user->direccion ?: null,
            ]);
            $id = (int) ($row['id_usuario'] ?? 0);

            $this->execute(
                'UPDATE usuario SET pais = ?, ciudad = ?, barrio = ? WHERE id_usuario = ?',
                [
                    $user->pais ?: null,
                    $user->ciudad ?: null,
                    $user->barrio ?: null,
                    $id,
                ]
            );

            return new User(
                nombre: $user->nombre,
                apellido: $user->apellido,
                correo: $user->correo,
                rol: Role::Cliente,
                id: $id,
                telefono: $user->telefono ?: null,
                pais: $user->pais ?: null,
                ciudad: $user->ciudad ?: null,
                barrio: $user->barrio ?: null,
                direccion: $user->direccion ?: null,
                activo: true
            );
        });
    }

    public function updateProfile(int $userId, array $profileData): void
    {
        $this->execute(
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

    /**
     * @return User[]
     */
    public function listActive(): array
    {
        $rows = $this->fetchAll(
            'SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol
             FROM usuario WHERE activo = TRUE ORDER BY fecha_registro DESC, id_usuario DESC'
        );

        return array_map(fn(array $row): User => $this->hydrate($row), $rows);
    }

    public function changeRole(int $userId, string $role): void
    {
        $this->execute('CALL sp_cambiar_rol(?,?)', [$userId, $role]);
    }

    public function softDelete(int $userId): void
    {
        $this->execute('CALL sp_eliminar_usuario(?)', [$userId]);
    }

    /**
     * @return User[]
     */
    public function listDeleted(): array
    {
        $rows = $this->fetchAll(
            'SELECT id_usuario, nombre, apellido, correo, telefono, rol
             FROM usuario WHERE activo = FALSE ORDER BY nombre'
        );

        return array_map(fn(array $row): User => $this->hydrate($row, false), $rows);
    }

    public function restore(int $userId): bool
    {
        if ($this->fetchOne('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = FALSE', [$userId]) === null) {
            return false;
        }
        $this->execute('UPDATE usuario SET activo = TRUE WHERE id_usuario = ?', [$userId]);
        return true;
    }

    private function hydrate(array $row, bool $activo = true): User
    {
        return new User(
            nombre: (string) ($row['nombre'] ?? ''),
            apellido: (string) ($row['apellido'] ?? ''),
            correo: (string) ($row['correo'] ?? ''),
            rol: (string) ($row['rol'] ?? Role::Cliente->value),
            id: isset($row['id_usuario']) ? (int) $row['id_usuario'] : null,
            telefono: $row['telefono'] ?? null,
            pais: $row['pais'] ?? null,
            ciudad: $row['ciudad'] ?? null,
            barrio: $row['barrio'] ?? null,
            direccion: $row['direccion'] ?? null,
            contrasenaHash: $row['contrasena_hash'] ?? null,
            activo: isset($row['activo']) ? (bool) $row['activo'] : $activo
        );
    }
}
