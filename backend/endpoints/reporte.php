<?php
// =====================================================================
// reporte.php - Endpoint de descarga de reportes en Excel (.xlsx).
// =====================================================================

ini_set('display_errors', '0');          // un aviso de PHP no debe corromper la descarga
date_default_timezone_set('America/Bogota');
session_start();

require_once __DIR__ . '/../config/config.php';

use App\Controllers\ReportController;
use App\Core\Database;
use App\Core\ExceptionHandler;
use App\Core\Response;
use App\Core\Router;
use App\Report\DeliveredOrdersReport;
use App\Report\PendingOrdersReport;
use App\Report\ReportRegistry;
use App\Report\ShippedOrdersReport;
use App\Report\TopAndBottomProductsReport;
use App\Report\UsersWithOrdersReport;
use App\Report\UsersWithoutOrdersReport;
use App\Repository\Pdo\ReportRepository;
use App\Services\AuthService;
use App\Services\MailerService;
use App\Services\ReportService;
use App\Services\XlsxExporter;

$db = Database::getConnection();
if (!($db instanceof PDO)) {
    Response::error('No se pudo conectar a MySQL', 500);
}

$reportRepository = new ReportRepository($db);
$registry = new ReportRegistry([
    new DeliveredOrdersReport($reportRepository),
    new PendingOrdersReport($reportRepository),
    new ShippedOrdersReport($reportRepository),
    new UsersWithOrdersReport($reportRepository),
    new UsersWithoutOrdersReport($reportRepository),
    new TopAndBottomProductsReport($reportRepository),
]);

$reportService = new ReportService($registry, new XlsxExporter());
$authService = new AuthService(new MailerService($db));
$reportController = new ReportController($reportService, $authService);

$router = new Router();
$router->register('download', fn(array $params) => $reportController->download($params));

(new ExceptionHandler())->run(fn() => $router->dispatch('download', $_GET));
