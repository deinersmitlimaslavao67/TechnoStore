<?php
// API de la tienda: usa procedimientos almacenados y vistas de MySQL.
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../services/mailer.php';   // notificaciones por correo

use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CategoryAdminController;
use App\Controllers\OrderController;
use App\Controllers\ProductAdminController;
use App\Controllers\ProfileController;
use App\Controllers\StoreController;
use App\Controllers\UserAdminController;
use App\Controllers\WalletController;
use App\Core\Database;
use App\Core\Response;
use App\Core\Router;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSettings;
use App\Services\AuthService;
use App\Services\OrderService;
use App\Services\WalletService;

// Ejecuta una consulta/CALL y devuelve las filas (o [] si no hay resultado)
function q(string $sql, array $p = []): array
{
    global $db;
    $st = $db->prepare($sql);
    $st->execute($p);
    $rows = $st->columnCount() ? $st->fetchAll() : [];
    $st->closeCursor();
    return $rows;
}

$db = Database::getConnection();
if (!($db instanceof PDO)) {
    Response::error('No se pudo conectar a MySQL. Verifica DB_HOST, DB_PORT, DB_NAME, DB_USER y DB_PASS.', 500);
}

function geoJson(string $url, ?array $payload = null): array
{
    $options = [
        'http' => [
            'method' => $payload === null ? 'GET' : 'POST',
            'header' => "Accept: application/json\r\nUser-Agent: TechnoStore/1.0\r\n" . ($payload === null ? '' : "Content-Type: application/json\r\n"),
            'content' => $payload === null ? '' : json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout' => 12,
            'ignore_errors' => true,
        ],
    ];
    $json = @file_get_contents($url, false, stream_context_create($options));
    $data = $json === false ? null : json_decode($json, true);
    return is_array($data) ? $data : [];
}

function countryNames(): array
{
    $data = geoJson('https://restcountries.com/v3.1/all?fields=name');
    $countries = [];
    foreach ($data as $country) {
        $name = $country['name']['common'] ?? '';
        if ($name !== '') $countries[] = $name;
    }
    sort($countries, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values(array_unique($countries));
}
// Precio histórico: guarda en cada línea de pedido el precio con el que se compró.
// Se aplica sola una vez por sesión; es idempotente (no hace falta ningún script).
function migrar(): void
{
    global $db;
    if ((int)($_SESSION['mig_version'] ?? 0) >= 2) return;
    try {
        if (empty($_SESSION['mig_recuperacion_ok'])) {
            $db->exec('CREATE TABLE IF NOT EXISTS token_recuperacion (
                token_hash CHAR(64) PRIMARY KEY,
                id_usuario INT NOT NULL,
                creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expira_en DATETIME NOT NULL,
                usado_en DATETIME NULL,
                INDEX idx_token_recuperacion_usuario (id_usuario),
                CONSTRAINT fk_token_recuperacion_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB');
            $_SESSION['mig_recuperacion_ok'] = 1;
        }
        if (!empty($_SESSION['mig_ok'])) return;

        $addUsuarioColumn = [
            'pais' => 'ALTER TABLE usuario ADD COLUMN pais VARCHAR(100) NULL AFTER telefono',
            'ciudad' => 'ALTER TABLE usuario ADD COLUMN ciudad VARCHAR(100) NULL AFTER pais',
            'barrio' => 'ALTER TABLE usuario ADD COLUMN barrio VARCHAR(100) NULL AFTER ciudad',
        ];
        foreach ($addUsuarioColumn as $column => $sql) {
            if (!q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = ?", [$column])) {
                try {
                    $db->exec($sql);
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) != 1060) throw $e;
                }
            }
        }
        $addPedidoColumn = [
            'pais_envio' => 'ALTER TABLE pedido ADD COLUMN pais_envio VARCHAR(100) NULL AFTER direccion_envio',
            'ciudad_envio' => 'ALTER TABLE pedido ADD COLUMN ciudad_envio VARCHAR(100) NULL AFTER pais_envio',
            'barrio_envio' => 'ALTER TABLE pedido ADD COLUMN barrio_envio VARCHAR(100) NULL AFTER ciudad_envio',
        ];
        foreach ($addPedidoColumn as $column => $sql) {
            if (!q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedido' AND COLUMN_NAME = ?", [$column])) {
                try {
                    $db->exec($sql);
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) != 1060) throw $e;
                }
            }
        }
        if (!q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detalle_pedido' AND COLUMN_NAME = 'precio_unitario'")) {
            try {
                $db->exec('ALTER TABLE detalle_pedido ADD COLUMN precio_unitario DECIMAL(12,2) NULL AFTER cantidad');
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) != 1060) throw $e;
            }   // 1060 = otra petición ya la creó
        }
        // Pedidos ya confirmados que aún no tienen precio guardado: se les fija el precio actual del producto
        $db->exec("UPDATE detalle_pedido d JOIN pedido pe ON pe.id_pedido = d.id_pedido JOIN producto p ON p.id_producto = d.id_producto
                   SET d.precio_unitario = p.precio WHERE d.precio_unitario IS NULL AND pe.estado <> 'CARRITO'");
        // Dinero digital (simulado): saldo por usuario + movimientos + comprobantes
        if (!q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'saldo_digital'")) {
            try {
                $db->exec('ALTER TABLE usuario ADD COLUMN saldo_digital DECIMAL(12,2) NOT NULL DEFAULT 10000000.00, ADD CONSTRAINT chk_usuario_saldo CHECK (saldo_digital >= 0)');
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) != 1060) throw $e;
            }
        }
        $db->exec('CREATE TABLE IF NOT EXISTS transaccion_digital (
            id_transaccion INT AUTO_INCREMENT PRIMARY KEY, id_usuario INT NOT NULL, id_pedido INT NULL,
            tipo ENUM(\'RECARGA\',\'PAGO\',\'REEMBOLSO\') NOT NULL, monto DECIMAL(12,2) NOT NULL,
            saldo_anterior DECIMAL(12,2) NOT NULL, saldo_posterior DECIMAL(12,2) NOT NULL,
            fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT chk_transaccion_monto CHECK (monto > 0),
            CONSTRAINT fk_transaccion_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
            CONSTRAINT fk_transaccion_pedido FOREIGN KEY (id_pedido) REFERENCES pedido (id_pedido) ON UPDATE CASCADE ON DELETE RESTRICT,
            INDEX idx_transaccion_usuario (id_usuario), INDEX idx_transaccion_pedido (id_pedido)) ENGINE=InnoDB');
        $db->exec('CREATE TABLE IF NOT EXISTS comprobante (
            id_comprobante INT AUTO_INCREMENT PRIMARY KEY, numero VARCHAR(20) NULL UNIQUE,
            id_pedido INT NOT NULL, id_usuario INT NOT NULL, id_transaccion INT NOT NULL,
            monto DECIMAL(12,2) NOT NULL, fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_comprobante_pedido FOREIGN KEY (id_pedido) REFERENCES pedido (id_pedido) ON UPDATE CASCADE ON DELETE RESTRICT,
            CONSTRAINT fk_comprobante_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
            CONSTRAINT fk_comprobante_transaccion FOREIGN KEY (id_transaccion) REFERENCES transaccion_digital (id_transaccion) ON UPDATE CASCADE ON DELETE RESTRICT,
            UNIQUE KEY uq_comprobante_pedido (id_pedido)) ENGINE=InnoDB');
        $db->exec('CREATE TABLE IF NOT EXISTS restablecimiento_contrasena (
            token_hash CHAR(64) NOT NULL PRIMARY KEY,
            id_usuario INT NOT NULL,
            vence DATETIME NOT NULL,
            fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_reset_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE,
            INDEX idx_reset_usuario_vence (id_usuario, vence)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $_SESSION['mig_version'] = 2;
    } catch (PDOException $e) {
        Response::error('No se pudo actualizar la base de datos: ' . $e->getMessage(), 500);
    }
}

$in = $_POST + $_GET;
$a  = $in['action'] ?? '';
$v  = fn(string $k, $d = '') => isset($in[$k]) ? trim((string)$in[$k]) : $d;

function me()
{
    return AuthService::currentUser();
}
function needLogin()
{
    return AuthService::needAuth();
}
function needAdmin()
{
    return AuthService::needAdmin();
}

migrar();

$productModel = new Product($db);
$categoryModel = new Category($db);
$storeSettingsModel = new StoreSettings($db);
$cartModel = new Cart($db);
$orderModel = new Order($db);

$orderService = new OrderService($orderModel, $cartModel);

$catalogController = new CatalogController($productModel, $categoryModel);
$productAdminController = new ProductAdminController($productModel);
$categoryAdminController = new CategoryAdminController($categoryModel);
$storeController = new StoreController($storeSettingsModel);
$cartController = new CartController($cartModel);
$orderController = new OrderController($orderService);

$router = new Router();

$router->register('obtener_tienda', function () use ($storeController) {
            $storeController->getPublic();
});
$router->register('listar_catalogo', function () use ($catalogController) {
            $catalogController->listCatalog();
});
$router->register('obtener_vista_catalogo', function () use ($catalogController) {
            $catalogController->getCatalogView();
});
$router->register('obtener_destacados', function () use ($catalogController) {
            $catalogController->getFeatured();
});
$router->register('buscar_productos', function () use ($catalogController, $v) {
            $catalogController->searchProducts($v('q'));
});
$router->register('listar_categorias', function () use ($catalogController) {
            $catalogController->listCategories();
});
$router->register('obtener_paises', function () {
            Response::json(['data' => countryNames()]);
});
$router->register('obtener_ciudades', function () use ($v) {
            $pais = $v('pais');
            if ($pais === '') Response::error('Selecciona un país');
            $query = $v('q');
            if ($query === '') Response::json(['data' => []]);
            $search = rawurlencode($query . ', ' . $pais);
            $data = geoJson("https://nominatim.openstreetmap.org/search?format=jsonv2&limit=12&addressdetails=1&featuretype=city&q=$search");
            $cities = [];
            foreach ($data as $place) {
                $address = $place['address'] ?? [];
                $city = $address['city'] ?? $address['town'] ?? $address['municipality'] ?? $address['village'] ?? '';
                if ($city !== '' && stripos($place['display_name'] ?? '', $pais) !== false) $cities[] = $city;
            }
            sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
            Response::json(['data' => $cities]);
});
$router->register('solicitar_recuperacion', [AuthController::class, 'solicitarRecuperacion']);
$router->register('restablecer_password', [AuthController::class, 'restablecerPassword']);

/* ---------- Sesión ---------- */
$router->register('sesion', [AuthController::class, 'sesion']);
$router->register('logout', [AuthController::class, 'logout']);
$router->register('forgot_password', [AuthController::class, 'forgotPassword']);
$router->register('reset_password', [AuthController::class, 'resetPassword']);
$router->register('login', [AuthController::class, 'login']);
$router->register('registrar', [AuthController::class, 'registrar']);

/* ---------- Cliente (usa SIEMPRE el id de la sesión) ---------- */
$router->register('agregar_carrito', function () use ($cartController, $in) {
    $cartController->add($in);
});
$router->register('pedidos_usuario', function () use ($orderController) {
    $orderController->listUserOrders();
});
$router->register('detalle_pedido', function () use ($orderController, $in) {
    $orderController->detail($in);
});
$router->register('ver_carrito', function () use ($cartController) {
    $cartController->view();
});
$router->register('actualizar_carrito', function () use ($cartController, $in) {
    $cartController->update($in);
});
$router->register('vaciar_carrito', function () use ($cartController) {
    $cartController->clear();
});

/* ---------- Dinero digital (saldo simulado) ---------- */
$router->register('saldo_digital', [WalletController::class, 'saldo']);
$router->register('recargar_saldo', [WalletController::class, 'recargar']);
$router->register('movimientos_saldo', [WalletController::class, 'movimientos']);
$router->register('obtener_comprobante', [WalletController::class, 'comprobante']);
$router->register('confirmar_pedido', function () use ($orderController, $in) {
    $orderController->confirm($in);
});
$router->register('cancelar_pedido', function () use ($orderController, $in) {
    $orderController->cancel($in);
});

/* ---------- Administrador ---------- */
$router->register('admin_productos', function () use ($productAdminController) {
            $productAdminController->listAdmin();
});
$router->register('obtener_producto', function () use ($productAdminController, $v) {
            $productAdminController->getProduct((int)$v('id_producto'));
});
$router->register('crear_producto', function () use ($productAdminController, $in) {
            $productAdminController->create($in);
});
$router->register('actualizar_producto', function () use ($productAdminController, $in) {
            $productAdminController->update($in);
});
$router->register('eliminar_producto', function () use ($productAdminController, $v) {
            $productAdminController->delete((int)$v('id_producto'));
});
$router->register('actualizar_stock', function () use ($productAdminController, $v) {
            $productAdminController->updateStock($v('nombre_producto'), (int)$v('nuevo_stock'));
});
$router->register('crear_categoria', function () use ($categoryAdminController, $in) {
            $categoryAdminController->create($in);
});
$router->register('actualizar_categoria', function () use ($categoryAdminController, $in) {
            $categoryAdminController->update($in);
});
$router->register('eliminar_categoria', function () use ($categoryAdminController, $v) {
            $categoryAdminController->delete((int)$v('id_categoria'));
});

/* ----- Pedidos (administrador) ----- */
$router->register('admin_pedidos', function () use ($orderController) {
    $orderController->listAdmin();
});
$router->register('cambiar_estado_pedido', function () use ($orderController, $in) {
    $orderController->changeStatus($in);
});

/* ----- Personalización de la tienda ----- */
$router->register('tienda_admin', function () use ($storeController) {
            $storeController->getAdmin();
});
$router->register('guardar_tienda', function () use ($storeController, $in) {
            $storeController->save($in);
});
$router->register('listar_usuarios', [UserAdminController::class, 'listar']);
$router->register('cambiar_rol', [UserAdminController::class, 'cambiarRol']);
$router->register('eliminar_usuario', [UserAdminController::class, 'eliminar']);

/* ---------- Usuarios: edición por el administrador ---------- */
$router->register('admin_actualizar_usuario', [UserAdminController::class, 'actualizar']);

/* ---------- Mi perfil (cliente o administrador sobre su propia cuenta) ---------- */
$router->register('perfil_obtener', [ProfileController::class, 'obtener']);
$router->register('perfil_actualizar', [ProfileController::class, 'actualizar']);
$router->register('cambiar_password', [ProfileController::class, 'cambiarPassword']);

/* ---------- Restaurar elementos dados de baja ---------- */
$router->register('listar_eliminados', function () use ($v, $productAdminController, $categoryAdminController) {
            needAdmin();
            switch ($v('tipo')) {
                case 'producto':
                    $productAdminController->listDeleted();
                    break;
                case 'categoria':
                    $categoryAdminController->listDeleted();
                    break;
                case 'usuario':
                    Response::json(['data' => UserAdminController::listarEliminados()]);
                default:
                    Response::error('Tipo no válido');
            }
});
$router->register('restaurar', function () use ($v, $productAdminController, $categoryAdminController) {
            needAdmin();
            $rid = (int)$v('id');
            switch ($v('tipo')) {
                case 'producto':
                    $productAdminController->restore($rid);
                    break;
                case 'categoria':
                    $categoryAdminController->restore($rid);
                    break;
                case 'usuario':
                    UserAdminController::restaurar($rid);
                    Response::json();
                default:
                    Response::error('Tipo no válido');
            }
});

/* ---------- Subida de imágenes (administrador) ---------- */
$router->register('subir_imagen', function () use ($v) {
            needAdmin();
            $f = $_FILES['archivo'] ?? null;
            $destino = $v('destino', 'logo');
            if (!in_array($destino, ['logo', 'banner'], true)) Response::error('Destino de imagen no válido');
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) Response::error('Elige una imagen');
            if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 2 * 1024 * 1024) Response::error('La imagen supera el máximo de 2 MB');
            if ($f['error'] !== UPLOAD_ERR_OK) Response::error('No se pudo subir el archivo');
            $info = @getimagesize($f['tmp_name']);
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (!$ext) Response::error('Formato no válido: usa JPG, PNG, GIF o WEBP');
            $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $destino;
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) Response::error("No se pudo crear la carpeta $destino (revisa permisos)", 500);
            $nombreArchivo = bin2hex(random_bytes(8)) . '.' . $ext;   // nombre aleatorio y extensión decidida por el servidor
            if (!move_uploaded_file($f['tmp_name'], $dir . DIRECTORY_SEPARATOR . $nombreArchivo)) Response::error("No se pudo guardar la imagen (revisa permisos de $destino)", 500);
            Response::json(['ruta' => "$destino/$nombreArchivo"]);
});

/* ---------- Público: detalle de un producto ---------- */
$router->register('detalle_producto', function () use ($catalogController, $v) {
            $catalogController->getProductDetail((int)$v('id_producto'));
});

try {
    $router->dispatch($a, $in);
} catch (PDOException $e) {
    $i = $e->errorInfo ?? [];
    if (($i[0] ?? '') === '45000')      Response::error($i[2] ?? 'Operación no permitida');          // mensajes de SIGNAL
    if (($i[1] ?? 0) == 1062)           Response::error('Ya existe un registro con ese correo o nombre');
    Response::error('Error de base de datos', 500);
}
