<?php
/**
 * Script de desarrollo (CLI) para inicializar contraseñas reales en usuarios de ejemplo.
 * NO se incluye ni ejecuta en producción.
 *
 * Uso: php backend/database/dev_seed_passwords.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo ejecutable desde CLI en entorno de desarrollo.');
}

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Core\Container;

$container = Container::bootstrap();
$pdo = $container->get(PDO::class);

$defaultPassword = getenv('DEV_SEED_PASSWORD') ?: '123456';
$hash = password_hash($defaultPassword, PASSWORD_DEFAULT);

$st = $pdo->prepare("UPDATE usuario SET contrasena_hash = ? WHERE contrasena_hash LIKE '\$2y\$10\$hashEjemplo%'");
$st->execute([$hash]);

echo 'Usuarios de desarrollo actualizados: ' . $st->rowCount() . PHP_EOL;
