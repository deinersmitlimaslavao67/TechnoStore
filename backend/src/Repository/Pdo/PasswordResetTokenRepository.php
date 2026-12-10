<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\PasswordResetToken;

/**
 * Repositorio PDO para tokens de recuperación y restablecimiento de contraseña.
 */
class PasswordResetTokenRepository extends BaseRepository
{
    /* ---------- Tokens de recuperación (token_recuperacion) ---------- */

    public function pruneRecoveryTokens(int $userId): void
    {
        $this->execute(
            'DELETE FROM token_recuperacion
             WHERE id_usuario = ? AND (expira_en <= NOW() OR (usado_en IS NOT NULL AND usado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)))',
            [$userId]
        );
    }

    public function countRecentRecoveryTokens(int $userId): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total FROM token_recuperacion
             WHERE id_usuario = ? AND creado_en >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$userId]
        );
        return (int) ($row['total'] ?? 0);
    }

    public function createRecoveryToken(int $userId, string $tokenHash): void
    {
        $this->execute(
            'UPDATE token_recuperacion SET usado_en = NOW() WHERE id_usuario = ? AND usado_en IS NULL',
            [$userId]
        );
        $this->execute(
            'INSERT INTO token_recuperacion (token_hash, id_usuario, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))',
            [$tokenHash, $userId]
        );
    }

    public function markRecoveryTokenUsedByHash(string $tokenHash): void
    {
        $this->execute('UPDATE token_recuperacion SET usado_en = NOW() WHERE token_hash = ?', [$tokenHash]);
    }

    public function findValidRecoveryTokenForUpdate(string $tokenHash): ?PasswordResetToken
    {
        $row = $this->fetchOne(
            'SELECT t.id_usuario FROM token_recuperacion t
             JOIN usuario u ON u.id_usuario = t.id_usuario AND u.activo = TRUE
             WHERE t.token_hash = ? AND t.usado_en IS NULL AND t.expira_en > NOW() FOR UPDATE',
            [$tokenHash]
        );

        return $row ? new PasswordResetToken((int) $row['id_usuario'], $tokenHash) : null;
    }

    public function markAllUserRecoveryTokensUsed(int $userId): void
    {
        $this->execute('UPDATE token_recuperacion SET usado_en = NOW() WHERE id_usuario = ? AND usado_en IS NULL', [$userId]);
    }

    /* ---------- Tokens de restablecimiento (restablecimiento_contrasena) ---------- */

    public function replacePasswordResetToken(int $userId, string $tokenHash): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
        $this->execute(
            'INSERT INTO restablecimiento_contrasena (token_hash, id_usuario, vence) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))',
            [$tokenHash, $userId]
        );
    }

    public function deletePasswordResetTokenByHash(string $tokenHash): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE token_hash = ?', [$tokenHash]);
    }

    public function findValidPasswordResetTokenForUpdate(string $tokenHash): ?PasswordResetToken
    {
        $row = $this->fetchOne(
            'SELECT r.id_usuario FROM restablecimiento_contrasena r
             JOIN usuario u ON u.id_usuario = r.id_usuario AND u.activo = TRUE
             WHERE r.token_hash = ? AND r.vence > NOW() FOR UPDATE',
            [$tokenHash]
        );

        return $row ? new PasswordResetToken((int) $row['id_usuario'], $tokenHash) : null;
    }

    public function deletePasswordResetTokensByUser(int $userId): void
    {
        $this->execute('DELETE FROM restablecimiento_contrasena WHERE id_usuario = ?', [$userId]);
    }
}
