<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\PasswordResetToken;

/**
 * Repositorio PDO unificado para tokens de restablecimiento de contraseña (tabla restablecimiento_contrasena).
 */
class PasswordResetTokenRepository extends BaseRepository
{
    public function replaceToken(int $userId, string $tokenHash): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
        $this->execute(
            'INSERT INTO restablecimiento_contrasena (token_hash, id_usuario, vence) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))',
            [$tokenHash, $userId]
        );
    }

    public function deleteByHash(string $tokenHash): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE token_hash = ?', [$tokenHash]);
    }

    public function findValidForUpdate(string $tokenHash): ?PasswordResetToken
    {
        $row = $this->fetchOne(
            'SELECT r.id_usuario FROM restablecimiento_contrasena r
             JOIN usuario u ON u.id_usuario = r.id_usuario AND u.activo = TRUE
             WHERE r.token_hash = ? AND r.vence > NOW() FOR UPDATE',
            [$tokenHash]
        );

        return $row ? new PasswordResetToken((int) $row['id_usuario'], $tokenHash) : null;
    }

    public function deleteByUser(int $userId): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
    }
}
