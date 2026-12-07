<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Services\AuthService;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Controlador de reportes de errores y sugerencias (feedback).
 */
class FeedbackController
{
    private static bool $schemaReady = false;

    private static function ensureSchema(PDO $db): void
    {
        if (self::$schemaReady) {
            return;
        }

        $exists = $db->prepare(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $exists->execute(['feedback_reportes']);
        if (!$exists->fetchColumn()) {
            $schemaPath = dirname(__DIR__, 2) . '/database/feedback_schema.sql';
            if (!is_file($schemaPath)) {
                throw new RuntimeException('No se encontró el esquema de reportes.');
            }
            $schema = file_get_contents($schemaPath);
            if ($schema === false || $db->exec($schema) === false) {
                throw new RuntimeException('No se pudo preparar el registro de reportes.');
            }
        }

        self::$schemaReady = true;
    }

    public static function handle(): void
    {
        $user = AuthService::currentUser();
        if (!is_array($user) || empty($user['id_usuario'])) {
            Response::error('Debes iniciar sesión para usar los reportes.', 401);
        }

        $db = Database::getConnection();
        if (!($db instanceof PDO)) {
            Response::error('No se pudo conectar con la base de datos.', 500);
        }

        try {
            self::ensureSchema($db);
            $action  = (string) ($_GET['action'] ?? '');
            $method  = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
            $isAdmin = ($user['rol'] ?? '') === 'ADMINISTRADOR';

            if ($method === 'GET' && $action === 'list') {
                if (!$isAdmin) {
                    Response::error('Solo para administradores.', 403);
                }
                $rows = $db->query(
                    "SELECT r.id_reporte, r.tipo, r.origen, r.detalle, r.stack_trace, r.pagina, r.estado,
                            r.fecha_creacion, u.nombre, u.apellido, u.correo
                       FROM feedback_reportes r
                       JOIN usuario u ON u.id_usuario = r.id_usuario
                      ORDER BY r.fecha_creacion DESC, r.id_reporte DESC
                      LIMIT 200"
                )->fetchAll();
                Response::json(['data' => $rows]);
            }

            if ($method !== 'POST') {
                Response::error('Método no permitido.', 405);
            }

            $input = json_decode((string) file_get_contents('php://input'), true);
            if (!is_array($input)) {
                Response::error('Solicitud no válida.', 400);
            }

            if ($action === 'submit') {
                self::submit($db, $user, $input);
            }

            if ($action === 'status') {
                self::updateStatus($db, $isAdmin, $input);
            }

            Response::error('Acción no válida.', 404);
        } catch (Throwable $e) {
            error_log('[TechnoStore feedback] ' . $e->getMessage());
            Response::error('No se pudo procesar el reporte.', 500);
        }
    }

    private static function submit(PDO $db, array $user, array $input): never
    {
        $type   = (string) ($input['tipo'] ?? '');
        $origin = (string) ($input['origen'] ?? 'USUARIO');
        $detail = trim((string) ($input['detalle'] ?? ''));
        $stack  = trim((string) ($input['stack_trace'] ?? ''));
        $page   = trim((string) ($input['pagina'] ?? ''));

        if (!in_array($type, ['ERROR', 'SUGERENCIA'], true)) {
            Response::error('Selecciona un tipo de reporte válido.', 422);
        }
        if (!in_array($origin, ['USUARIO', 'JAVASCRIPT'], true)) {
            $origin = 'USUARIO';
        }
        if ($detail === '' || mb_strlen($detail, 'UTF-8') > 2000) {
            Response::error('El reporte debe tener entre 1 y 2000 caracteres.', 422);
        }

        $recent = $db->prepare(
            'SELECT COUNT(*) FROM feedback_reportes WHERE id_usuario = ? AND fecha_creacion >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)'
        );
        $recent->execute([(int) $user['id_usuario']]);
        if ((int) $recent->fetchColumn() >= 20) {
            Response::error('Alcanzaste el límite temporal de reportes. Inténtalo más tarde.', 429);
        }

        $insert = $db->prepare(
            'INSERT INTO feedback_reportes (id_usuario, tipo, origen, detalle, stack_trace, pagina)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            (int) $user['id_usuario'],
            $type,
            $origin,
            $detail,
            $origin === 'JAVASCRIPT' && $stack !== '' ? mb_substr($stack, 0, 6000, 'UTF-8') : null,
            mb_substr($page, 0, 500, 'UTF-8'),
        ]);

        Response::json(['id_reporte' => (int) $db->lastInsertId()], 201);
    }

    private static function updateStatus(PDO $db, bool $isAdmin, array $input): never
    {
        if (!$isAdmin) {
            Response::error('Solo para administradores.', 403);
        }
        $id     = filter_var($input['id_reporte'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($input['estado'] ?? '');
        if (!$id || !in_array($status, ['NUEVO', 'EN_REVISION', 'RESUELTO'], true)) {
            Response::error('Identificador o estado no válido.', 422);
        }

        $update = $db->prepare('UPDATE feedback_reportes SET estado = ? WHERE id_reporte = ?');
        $update->execute([$status, $id]);
        if ($update->rowCount() === 0) {
            $exists = $db->prepare('SELECT 1 FROM feedback_reportes WHERE id_reporte = ?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                Response::error('Reporte no encontrado.', 404);
            }
        }

        Response::json();
    }
}
