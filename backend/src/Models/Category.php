<?php

namespace App\Models;

use InvalidArgumentException;
use PDO;
use RuntimeException;

class Category
{
    public function __construct(private PDO $db)
    {
    }

    public function listActive(): array
    {
        return $this->fetchAll('CALL sp_listar_categorias()');
    }

    public function create(string $name, ?string $description = null): void
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('El nombre es obligatorio', 400);
        }
        $cleanDesc = $description !== null ? trim($description) : '';
        $this->execute('CALL sp_crear_categoria(?,?)', [$cleanName, $cleanDesc !== '' ? $cleanDesc : null]);
    }

    public function update(int $id, string $name, ?string $description = null): void
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('El nombre es obligatorio', 400);
        }
        $cleanDesc = $description !== null ? trim($description) : '';
        $this->execute('CALL sp_actualizar_categoria(?,?,?)', [$id, $cleanName, $cleanDesc !== '' ? $cleanDesc : null]);
    }

    public function softDelete(int $id): void
    {
        $this->execute('CALL sp_eliminar_categoria(?)', [$id]);
    }

    public function listDeleted(): array
    {
        return $this->fetchAll(
            'SELECT id_categoria, nombre, descripcion FROM categoria WHERE activa = FALSE ORDER BY nombre'
        );
    }

    public function restore(int $id): void
    {
        if (!$this->fetchOne('SELECT 1 FROM categoria WHERE id_categoria = ? AND activa = FALSE', [$id])) {
            throw new RuntimeException('Categoría no encontrada entre las eliminadas', 404);
        }
        $this->execute('UPDATE categoria SET activa = TRUE WHERE id_categoria = ?', [$id]);
    }

    private function fetchAll(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    private function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? null;
    }

    private function execute(string $sql, array $params = []): void
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $st->closeCursor();
    }
}
