#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/backend/src/autoload.php';

use App\Core\Container;

/**
 * Ejecutor CLI de migraciones SQL versionadas usando la tabla schema_migrations.
 */
final class MigrationRunner
{
    public function __construct(
        private PDO $db,
        private string $migrationsDir
    ) {
    }

    public function ensureMigrationsTable(): void
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(120) PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /**
     * @return string[]
     */
    public function getAppliedVersions(): array
    {
        $this->ensureMigrationsTable();
        $rows = $this->db->query('SELECT version FROM schema_migrations ORDER BY version ASC')->fetchAll(PDO::FETCH_COLUMN);

        return array_map('strval', $rows ?: []);
    }

    /**
     * @return array<string, string> version => absolute file path
     */
    public function discoverMigrationFiles(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }

        $files = glob($this->migrationsDir . DIRECTORY_SEPARATOR . '[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_NATURAL);

        $migrations = [];
        foreach ($files as $file) {
            $migrations[basename($file, '.sql')] = $file;
        }

        return $migrations;
    }

    /**
     * @return array{applied: string[], skipped: string[]}
     */
    public function migrate(): array
    {
        $applied = array_flip($this->getAppliedVersions());
        $files = $this->discoverMigrationFiles();
        $newlyApplied = [];
        $skipped = [];

        foreach ($files as $version => $path) {
            if (isset($applied[$version])) {
                $skipped[] = $version;
                continue;
            }

            $sql = file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException("No se pudo leer la migración: {$path}");
            }

            foreach ($this->splitStatements($sql) as $statement) {
                try {
                    $this->db->exec($statement);
                } catch (PDOException $e) {
                    // 1060 = columna duplicada, 1061 = índice duplicado, 3822 = constraint CHECK duplicado (BD ya actualizada previamente)
                    $driverCode = (int) ($e->errorInfo[1] ?? 0);
                    if (!in_array($driverCode, [1060, 1061, 3822], true)) {
                        throw $e;
                    }
                }
            }

            $stmt = $this->db->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
            $stmt->execute([$version]);
            $newlyApplied[] = $version;
        }

        return [
            'applied' => $newlyApplied,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return string[]
     */
    private function splitStatements(string $sql): array
    {
        $clean = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = array_map('trim', explode(';', $clean));

        return array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
    }
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $migrationsDir = dirname(__DIR__) . '/backend/database/migrations';

    try {
        $pdo = Container::bootstrap()->get(PDO::class);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Error de conexión: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    $runner = new MigrationRunner($pdo, $migrationsDir);
    $statusOnly = in_array('--status', $argv, true);

    if ($statusOnly) {
        $applied = array_flip($runner->getAppliedVersions());
        foreach (array_keys($runner->discoverMigrationFiles()) as $version) {
            echo (isset($applied[$version]) ? '[APPLIED] ' : '[PENDING] ') . $version . PHP_EOL;
        }
        exit(0);
    }

    $result = $runner->migrate();
    foreach ($result['skipped'] as $version) {
        echo "[SKIPPED] {$version}" . PHP_EOL;
    }
    foreach ($result['applied'] as $version) {
        echo "[APPLIED] {$version}" . PHP_EOL;
    }
    if ($result['applied'] === [] && $result['skipped'] === []) {
        echo "No se encontraron archivos de migración." . PHP_EOL;
    }
}
