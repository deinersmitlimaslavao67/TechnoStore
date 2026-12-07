<?php
// =====================================================================
// reporte.php - Endpoint de descarga de reportes en Excel (.xlsx).
// Delega en App\Controllers\ReportController y App\Services\ReportService.
//
//   reporte.php?tipo=pedidos_entregados
//   reporte.php?tipo=pedidos_pendientes
//   reporte.php?tipo=pedidos_enviados
//   reporte.php?tipo=usuarios_con_pedidos
//   reporte.php?tipo=usuarios_sin_pedidos
//   reporte.php?tipo=productos_mas_menos_comprados
// =====================================================================

ini_set('display_errors', '0');          // un aviso de PHP no debe corromper la descarga
date_default_timezone_set('America/Bogota');
session_start();

require_once __DIR__ . '/../config/config.php';

use App\Controllers\ReportController;
use App\Core\Database;
use App\Core\Response;
use App\Services\ReportService;

$db = Database::getConnection();
if (!($db instanceof PDO)) {
    Response::error('No se pudo conectar a MySQL', 500);
}

$reportController = new ReportController(new ReportService($db));
$reportController->download($_GET);
