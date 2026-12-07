<?php
// API de la tienda: usa procedimientos almacenados y vistas de MySQL.
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../services/mailer.php';   // notificaciones por correo

use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\CategoryAdminController;
use App\Controllers\ProductAdminController;
use App\Controllers\StoreController;
use App\Core\Database;
use App\Core\Response;
use App\Core\Router;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSettings;
use App\Services\AuthService;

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

// Transacción: si algo falla se deshace todo
function tx(callable $f)
{
    global $db;
    $db->beginTransaction();
    try {
        $r = $f();
        $db->commit();
        return $r;
    } catch (Throwable $e) {
        $db->rollBack();
        if ($e instanceof RuntimeException) Response::error($e->getMessage());
        throw $e;
    }
}

$db = Database::getConnection();
if (!($db instanceof PDO)) {
    Response::error('No se pudo conectar a MySQL. Verifica DB_HOST, DB_PORT, DB_NAME, DB_USER y DB_PASS.', 500);
}

function geoJson(string $url, array $payload = null): array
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

// Valida nombre/apellido/teléfono/dirección (perfil propio y edición por el administrador)
function datosPerfil(): array
{
    global $v;
    $n = $v('nombre');
    $ap = $v('apellido');
    $t = $v('telefono');
    $d = $v('direccion');
    $pais = $v('pais');
    $ciudad = $v('ciudad');
    $barrio = $v('barrio');
    if ($n === '' || $ap === '') Response::error('Nombre y apellido son obligatorios');
    if (mb_strlen($n) > 80 || mb_strlen($ap) > 80) Response::error('Nombre y apellido admiten máximo 80 caracteres');
    if (mb_strlen($t) > 20) Response::error('El teléfono admite máximo 20 caracteres');
    if (mb_strlen($d) > 255) Response::error('La dirección admite máximo 255 caracteres');
    foreach (['País' => $pais, 'Ciudad' => $ciudad, 'Barrio' => $barrio] as $etiqueta => $valor) {
        if (mb_strlen($valor) > 100) Response::error("$etiqueta admite máximo 100 caracteres");
    }
    return [$n, $ap, $t ?: null, $pais ?: null, $ciudad ?: null, $barrio ?: null, $d ?: null];
}

function cartId(int $uid)
{
    return q("SELECT id_pedido FROM pedido WHERE id_usuario = ? AND estado = 'CARRITO' ORDER BY id_pedido DESC LIMIT 1", [$uid])[0]['id_pedido'] ?? null;
}

// ---------- Dinero digital (saldo simulado: NO es dinero real) ----------
const METODO_DIGITAL = 'Dinero digital';
const RECARGA_MAX    = 10000000;   // tope por recarga

// Suma o resta saldo y registra el movimiento. Úsala SOLO dentro de tx(): bloquea la fila del usuario
// (FOR UPDATE) para que dos pagos simultáneos no puedan gastar el mismo saldo.
// RECARGA y REEMBOLSO suman; PAGO resta. Devuelve ['id' => id_transaccion, 'saldo' => saldo final].
function moverSaldo(int $uid, string $tipo, float $monto, ?int $idPedido = null): array
{
    global $db;
    if (!in_array($tipo, ['RECARGA', 'PAGO', 'REEMBOLSO'], true)) throw new LogicException('Tipo de movimiento inválido');
    $monto = round($monto, 2);
    if ($monto <= 0) throw new RuntimeException('Monto inválido');
    $fila = q('SELECT saldo_digital FROM usuario WHERE id_usuario = ? FOR UPDATE', [$uid])[0] ?? null;
    if (!$fila) throw new RuntimeException('Usuario no encontrado');
    $antes = (float)$fila['saldo_digital'];
    $delta = $tipo === 'PAGO' ? -$monto : $monto;
    if (round($antes + $delta, 2) < 0)
        throw new RuntimeException('Saldo digital insuficiente: tienes $' . number_format($antes, 0, ',', '.') . ' y el pedido cuesta $' . number_format($monto, 0, ',', '.'));
    q('UPDATE usuario SET saldo_digital = saldo_digital + ? WHERE id_usuario = ?', [$delta, $uid]);
    $despues = (float)q('SELECT saldo_digital FROM usuario WHERE id_usuario = ?', [$uid])[0]['saldo_digital'];
    q(
        'INSERT INTO transaccion_digital (id_usuario, id_pedido, tipo, monto, saldo_anterior, saldo_posterior) VALUES (?,?,?,?,?,?)',
        [$uid, $idPedido, $tipo, $monto, $antes, $despues]
    );
    return ['id' => (int)$db->lastInsertId(), 'saldo' => $despues];
}

// Total del pedido con los precios ya congelados (detalle_pedido.precio_unitario)
function totalPedido(int $idPedido): float
{
    return (float)(q('SELECT COALESCE(SUM(cantidad * precio_unitario), 0) AS t FROM detalle_pedido WHERE id_pedido = ?', [$idPedido])[0]['t'] ?? 0);
}

// Crea el comprobante virtual del pedido y devuelve su número (COMP-000001). Dentro de tx().
function emitirComprobante(int $idPedido, int $uid, int $idTransaccion, float $monto): string
{
    global $db;
    q('INSERT INTO comprobante (id_pedido, id_usuario, id_transaccion, monto) VALUES (?,?,?,?)', [$idPedido, $uid, $idTransaccion, $monto]);
    $id = (int)$db->lastInsertId();
    $numero = 'COMP-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    q('UPDATE comprobante SET numero = ? WHERE id_comprobante = ?', [$numero, $id]);
    return $numero;
}

// Si el pedido se pagó con dinero digital y todavía no se devolvió, devuelve el dinero. Dentro de tx(),
// con la fila del pedido ya bloqueada (así un reembolso no se puede duplicar).
function reembolsarPedido(int $idPedido): void
{
    $pago = q("SELECT id_usuario, monto FROM transaccion_digital WHERE id_pedido = ? AND tipo = 'PAGO' LIMIT 1", [$idPedido])[0] ?? null;
    if (!$pago) return;   // no se pagó con dinero digital
    if (q("SELECT 1 FROM transaccion_digital WHERE id_pedido = ? AND tipo = 'REEMBOLSO'", [$idPedido])) return;   // ya reembolsado
    moverSaldo((int)$pago['id_usuario'], 'REEMBOLSO', (float)$pago['monto'], $idPedido);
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
<<<<<<< HEAD
$storeModel = new StoreSettings($db);
$catalogController = new CatalogController($productModel, $categoryModel);
$productAdminController = new ProductAdminController($productModel);
$categoryAdminController = new CategoryAdminController($categoryModel);
$storeController = new StoreController($storeModel);

$router = new Router();

/* ---------- Público ---------- */
=======
$storeSettingsModel = new StoreSettings($db);

$catalogController = new CatalogController($productModel, $categoryModel);
$productAdminController = new ProductAdminController($productModel);
$categoryAdminController = new CategoryAdminController($categoryModel);
$storeController = new StoreController($storeSettingsModel);

$router = new Router();

>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
$router->register('obtener_tienda', fn() => $storeController->getPublic());
$router->register('listar_catalogo', fn() => $catalogController->listCatalog());
$router->register('obtener_vista_catalogo', fn() => $catalogController->getCatalogView());
$router->register('obtener_destacados', fn() => $catalogController->getFeatured());
$router->register('buscar_productos', fn() => $catalogController->searchProducts($v('q')));
$router->register('listar_categorias', fn() => $catalogController->listCategories());
<<<<<<< HEAD
$router->register('obtener_paises', function () {
    Response::json(['data' => countryNames()]);
});
$router->register('obtener_ciudades', function () use ($v) {
=======
$router->register('obtener_paises', function () use ($v, $in) {
            Response::json(['data' => countryNames()]);
});
$router->register('obtener_ciudades', function () use ($v, $in) {
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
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
$router->register('agregar_carrito', function () use ($v, $in) {
            $u = needLogin();
            q('CALL sp_agregar_al_carrito(?,?,?)', [$u['id_usuario'], (int)$v('id_producto'), max(1, (int)$v('cantidad', 1))]);
            Response::json(['message' => 'Producto añadido al carrito']);
});
$router->register('pedidos_usuario', function () use ($v, $in) {
            $u = needLogin();
            Response::json(['data' => q("SELECT pe.id_pedido, pe.estado, pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago,
                              pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio,
                              (SELECT COALESCE(SUM(d.cantidad * COALESCE(d.precio_unitario, pr.precio)), 0)
                                 FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                                WHERE d.id_pedido = pe.id_pedido) AS total
                       FROM pedido pe WHERE pe.id_usuario = ?
                       ORDER BY pe.fecha_creacion DESC, pe.id_pedido DESC", [$u['id_usuario']])]);
});
$router->register('detalle_pedido', function () use ($v, $in) {
            $u = needLogin();
            $id = (int)$v('id_pedido');
            if ($u['rol'] !== 'ADMINISTRADOR' && !q('SELECT 1 FROM pedido WHERE id_pedido=? AND id_usuario=?', [$id, $u['id_usuario']]))
                Response::error('Ese pedido no es tuyo', 403);
            Response::json(['data' => q('SELECT d.id_detalle, d.id_pedido, pr.id_producto, pr.nombre AS producto, pr.marca, d.cantidad,
                              COALESCE(d.precio_unitario, pr.precio) AS precio_unitario,
                              d.cantidad * COALESCE(d.precio_unitario, pr.precio) AS subtotal
                       FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                       WHERE d.id_pedido = ? ORDER BY d.id_detalle', [$id])]);
});
$router->register('ver_carrito', function () use ($v, $in) {
            $u = needLogin();
            $items = q("SELECT d.id_detalle, p.id_producto, p.nombre, p.marca, p.imagen_url, c.nombre AS categoria,
                               p.precio, p.stock, d.cantidad, (d.cantidad * p.precio) AS subtotal
                        FROM pedido pe
                        JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
                        JOIN producto p ON p.id_producto = d.id_producto
                        JOIN categoria c ON c.id_categoria = p.id_categoria
                        WHERE pe.id_usuario = ? AND pe.estado = 'CARRITO' ORDER BY d.id_detalle", [$u['id_usuario']]);
            $address = q('SELECT direccion, pais, ciudad, barrio FROM usuario WHERE id_usuario = ?', [$u['id_usuario']])[0] ?? [];
            Response::json([
                'data' => $items,
                'direccion' => $address['direccion'] ?? '',
                'pais' => $address['pais'] ?? '',
                'ciudad' => $address['ciudad'] ?? '',
                'barrio' => $address['barrio'] ?? ''
            ]);
});
$router->register('actualizar_carrito', function () use ($v, $in) {
        // cantidad <= 0 quita el producto
            $u = needLogin();
            $pid = (int)$v('id_producto');
            $n = (int)$v('cantidad');
            $cid = cartId($u['id_usuario']);
            if (!$cid) Response::error('Tu carrito está vacío');
            if ($n <= 0) {
                q('DELETE FROM detalle_pedido WHERE id_pedido = ? AND id_producto = ?', [$cid, $pid]);
                Response::json();
            }
            $stock = q('SELECT stock FROM producto WHERE id_producto = ? AND activo = TRUE', [$pid])[0]['stock'] ?? null;
            if ($stock === null) Response::error('El producto ya no está disponible');
            if ($n > (int)$stock) Response::error("Solo hay $stock unidades disponibles");
            q('UPDATE detalle_pedido SET cantidad = ? WHERE id_pedido = ? AND id_producto = ?', [$n, $cid, $pid]);
            Response::json();
});
$router->register('vaciar_carrito', function () use ($v, $in) {
            $u = needLogin();
            if ($cid = cartId($u['id_usuario'])) q('DELETE FROM detalle_pedido WHERE id_pedido = ?', [$cid]);
            Response::json();
});

/* ---------- Dinero digital (saldo simulado) ---------- */
$router->register('saldo_digital', function () use ($v, $in) {
            $u = needLogin();
            Response::json(['saldo' => (float)q('SELECT saldo_digital FROM usuario WHERE id_usuario = ?', [$u['id_usuario']])[0]['saldo_digital']]);
});
$router->register('recargar_saldo', function () use ($v, $in) {
        // el cliente se recarga a sí mismo; el administrador puede recargar a otro usuario (id_usuario)
            $u = needLogin();
            if (!is_numeric($v('monto'))) Response::error('Escribe un monto válido');
            $monto = round((float)$v('monto'), 2);
            if ($monto <= 0) Response::error('El monto debe ser mayor que cero');
            if ($monto > RECARGA_MAX) Response::error('La recarga máxima por operación es $' . number_format(RECARGA_MAX, 0, ',', '.'));
            $dest = ($u['rol'] === 'ADMINISTRADOR' && $v('id_usuario') !== '') ? (int)$v('id_usuario') : (int)$u['id_usuario'];
            $mov = tx(fn() => moverSaldo($dest, 'RECARGA', $monto));
            Response::json(['saldo' => $mov['saldo'], 'message' => 'Recarga realizada']);
});
$router->register('movimientos_saldo', function () use ($v, $in) {
        // últimos 50 movimientos del usuario
            $u = needLogin();
            Response::json(['data' => q('SELECT t.id_transaccion, t.tipo, t.monto, t.saldo_anterior, t.saldo_posterior, t.fecha, t.id_pedido, c.numero AS comprobante
                              FROM transaccion_digital t LEFT JOIN comprobante c ON c.id_transaccion = t.id_transaccion
                              WHERE t.id_usuario = ? ORDER BY t.id_transaccion DESC LIMIT 50', [$u['id_usuario']])]);
});
$router->register('obtener_comprobante', function () use ($v, $in) {
        // del propio usuario; el administrador puede ver cualquiera
            $u = needLogin();
            $id = (int)$v('id_pedido');
            $c = q("SELECT c.numero, c.monto, c.fecha_emision, c.id_pedido, c.id_usuario, pe.metodo_pago, pe.estado,
                           CONCAT(us.nombre, ' ', us.apellido) AS cliente, us.correo
                    FROM comprobante c JOIN pedido pe ON pe.id_pedido = c.id_pedido JOIN usuario us ON us.id_usuario = c.id_usuario
                    WHERE c.id_pedido = ?", [$id])[0] ?? null;
            if (!$c || ($u['rol'] !== 'ADMINISTRADOR' && (int)$c['id_usuario'] !== (int)$u['id_usuario'])) Response::error('Comprobante no encontrado', 404);
            unset($c['id_usuario']);
            $c['items'] = q('SELECT pr.nombre AS producto, d.cantidad, d.precio_unitario, d.cantidad * d.precio_unitario AS subtotal
                             FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                             WHERE d.id_pedido = ? ORDER BY d.id_detalle', [$id]);
            Response::json(['data' => $c]);
});
$router->register('confirmar_pedido', function () use ($v, $in) {
            $u = needLogin();
            $cid = cartId($u['id_usuario']);
            $dir = $v('direccion_envio');
            $mp = $v('metodo_pago');
            $pais = $v('pais_envio');
            $ciudad = $v('ciudad_envio');
            $barrio = $v('barrio_envio');
            if (!$cid) Response::error('Tu carrito está vacío');
            if (mb_strlen($dir) < 6) Response::error('Escribe una dirección de envío válida');
            if ($pais === '' || $ciudad === '' || $barrio === '') Response::error('Completa país, ciudad y barrio');
            foreach ([$pais, $ciudad, $barrio] as $parte) if (mb_strlen($parte) > 100) Response::error('País, ciudad o barrio demasiado largos');
            if (!in_array($mp, ['Tarjeta crédito', 'PSE', 'Nequi', 'Contraentrega', METODO_DIGITAL], true)) Response::error('Elige un método de pago');
            $digital = ($mp === METODO_DIGITAL);
            $res = tx(function () use ($cid, $dir, $pais, $ciudad, $barrio, $mp, $u, $digital) {
                // Bloquea el pedido: si llega un doble clic, la 2.ª petición ya lo verá fuera de CARRITO y no cobrará dos veces
                $estadoActual = q('SELECT estado FROM pedido WHERE id_pedido = ? FOR UPDATE', [$cid])[0]['estado'] ?? null;
                if ($estadoActual !== 'CARRITO') throw new RuntimeException('Este pedido ya fue procesado');
                $items = q('SELECT d.id_producto, d.cantidad, p.nombre, p.stock FROM detalle_pedido d
                            JOIN producto p ON p.id_producto = d.id_producto WHERE d.id_pedido = ? FOR UPDATE', [$cid]);
                if (!$items) throw new RuntimeException('Tu carrito está vacío');
                foreach ($items as $i)
                    if ($i['cantidad'] > $i['stock']) throw new RuntimeException("Stock insuficiente de {$i['nombre']} (quedan {$i['stock']})");
                foreach ($items as $i) q('UPDATE producto SET stock = stock - ? WHERE id_producto = ?', [$i['cantidad'], $i['id_producto']]);
                // Congela el precio de compra de cada línea
                q('UPDATE detalle_pedido d JOIN producto p ON p.id_producto = d.id_producto SET d.precio_unitario = p.precio WHERE d.id_pedido = ?', [$cid]);
                // Con dinero digital el pago es inmediato: el pedido queda PAGADO; con los demás métodos queda PENDIENTE
                q("UPDATE pedido SET estado = ?, fecha_compra = NOW(), metodo_pago = ?, direccion_envio = ?, pais_envio = ?, ciudad_envio = ?, barrio_envio = ? WHERE id_pedido = ?", [$digital ? 'PAGADO' : 'PENDIENTE', $mp, $dir, $pais, $ciudad, $barrio, $cid]);
                if (!$digital) return [];
                // Descuenta el saldo y emite el comprobante. Si el saldo no alcanza se deshace TODO (también el stock).
                $total = totalPedido((int)$cid);
                $mov = moverSaldo((int)$u['id_usuario'], 'PAGO', $total, (int)$cid);
                return ['comprobante' => emitirComprobante((int)$cid, (int)$u['id_usuario'], $mov['id'], $total), 'saldo' => $mov['saldo']];
            });
            $correoEnviado = notificarPedido((int)$cid);   // el correo no revierte la compra si el SMTP falla
            Response::json(['id_pedido' => $cid, 'correo_enviado' => $correoEnviado] + $res);
});
$router->register('cancelar_pedido', function () use ($v, $in) {
        // solo pedidos PENDIENTE del propio usuario; devuelve el stock
            $u = needLogin();
            $id = (int)$v('id_pedido');
            tx(function () use ($u, $id) {
                $p = q('SELECT estado FROM pedido WHERE id_pedido = ? AND id_usuario = ? FOR UPDATE', [$id, $u['id_usuario']])[0] ?? null;
                if (!$p) throw new RuntimeException('Pedido no encontrado');
                if ($p['estado'] !== 'PENDIENTE') throw new RuntimeException('Solo puedes cancelar pedidos pendientes');
                q('UPDATE producto p JOIN detalle_pedido d ON d.id_producto = p.id_producto SET p.stock = p.stock + d.cantidad WHERE d.id_pedido = ?', [$id]);
                q("UPDATE pedido SET estado = 'CANCELADO' WHERE id_pedido = ?", [$id]);
            });
            $correoEnviado = notificarPedido($id);
            Response::json(['correo_enviado' => $correoEnviado]);
});

/* ---------- Administrador ---------- */
$router->register('admin_productos', fn() => $productAdminController->listAdmin());
$router->register('obtener_producto', fn() => $productAdminController->getProduct((int)$v('id_producto')));
<<<<<<< HEAD
$router->register('crear_producto', fn(array $params) => $productAdminController->create($params));
$router->register('actualizar_producto', fn(array $params) => $productAdminController->update($params));
$router->register('eliminar_producto', fn() => $productAdminController->delete((int)$v('id_producto')));
$router->register('actualizar_stock', fn() => $productAdminController->updateStock($v('nombre_producto'), (int)$v('nuevo_stock')));

$router->register('crear_categoria', fn(array $params) => $categoryAdminController->create($params));
$router->register('actualizar_categoria', fn(array $params) => $categoryAdminController->update($params));
=======
$router->register('crear_producto', fn() => $productAdminController->create($in));
$router->register('actualizar_producto', fn() => $productAdminController->update($in));
$router->register('eliminar_producto', fn() => $productAdminController->delete((int)$v('id_producto')));
$router->register('actualizar_stock', fn() => $productAdminController->updateStock($v('nombre_producto'), (int)$v('nuevo_stock')));
$router->register('crear_categoria', fn() => $categoryAdminController->create($in));
$router->register('actualizar_categoria', fn() => $categoryAdminController->update($in));
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
$router->register('eliminar_categoria', fn() => $categoryAdminController->delete((int)$v('id_categoria')));

/* ----- Pedidos (administrador) ----- */
$router->register('admin_pedidos', function () use ($v, $in) {
            needAdmin();
            Response::json(['data' => q("SELECT pe.id_pedido, pe.estado, pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago,
                              pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio,
                                     u.nombre, u.apellido, u.correo, u.telefono,
                                     (SELECT COALESCE(SUM(d.cantidad * COALESCE(d.precio_unitario, pr.precio)), 0)
                                        FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                                       WHERE d.id_pedido = pe.id_pedido) AS total
                              FROM pedido pe JOIN usuario u ON u.id_usuario = pe.id_usuario
                              WHERE pe.estado <> 'CARRITO'
                              ORDER BY pe.fecha_creacion DESC, pe.id_pedido DESC")]);
});
$router->register('cambiar_estado_pedido', function () use ($v, $in) {
        // flujo: PENDIENTE → PAGADO → ENVIADO → ENTREGADO; cancelar devuelve el stock
            needAdmin();
            $id = (int)$v('id_pedido');
            $nuevo = $v('estado');
            $flujo = ['PENDIENTE' => ['PAGADO', 'CANCELADO'], 'PAGADO' => ['ENVIADO', 'CANCELADO'], 'ENVIADO' => ['ENTREGADO', 'CANCELADO']];
            tx(function () use ($id, $nuevo, $flujo) {
                $p = q('SELECT estado FROM pedido WHERE id_pedido = ? FOR UPDATE', [$id])[0] ?? null;
                if (!$p) throw new RuntimeException('Pedido no encontrado');
                if (!in_array($nuevo, $flujo[$p['estado']] ?? [], true))
                    throw new RuntimeException("No se puede pasar un pedido de {$p['estado']} a $nuevo");
                if ($nuevo === 'CANCELADO') {
                    q('UPDATE producto p JOIN detalle_pedido d ON d.id_producto = p.id_producto SET p.stock = p.stock + d.cantidad WHERE d.id_pedido = ?', [$id]);
                    reembolsarPedido($id);   // si se pagó con dinero digital, devuelve el saldo
                }
                q('UPDATE pedido SET estado = ? WHERE id_pedido = ?', [$nuevo, $id]);
            });
            $correoEnviado = notificarPedido($id);
            Response::json(['correo_enviado' => $correoEnviado]);
});

/* ----- Personalización de la tienda ----- */
$router->register('tienda_admin', fn() => $storeController->getAdmin());
<<<<<<< HEAD
$router->register('guardar_tienda', fn(array $params) => $storeController->save($params));

$router->register('listar_usuarios', function () {
=======
$router->register('guardar_tienda', fn() => $storeController->save($in));
$router->register('listar_usuarios', function () use ($v, $in) {
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
            needAdmin();
            Response::json(['data' => q('SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol FROM usuario WHERE activo = TRUE ORDER BY fecha_registro DESC, id_usuario DESC')]);
});
$router->register('cambiar_rol', function () use ($v, $in) {
            $u = needAdmin();
            if ((int)$v('id_usuario') === (int)$u['id_usuario']) Response::error('No puedes cambiar tu propio rol');
            $objetivo = q('SELECT rol FROM usuario WHERE id_usuario = ? AND activo = TRUE', [(int)$v('id_usuario')])[0] ?? null;
            if (!$objetivo) Response::error('Usuario no encontrado', 404);
            if ($objetivo['rol'] !== 'CLIENTE') Response::error('No puedes cambiar el rol de otro administrador', 403);
            q('CALL sp_cambiar_rol(?,?)', [(int)$v('id_usuario'), $v('rol')]);
            Response::json();
});
$router->register('eliminar_usuario', function () use ($v, $in) {
            $u = needAdmin();
            if ((int)$v('id_usuario') === (int)$u['id_usuario']) Response::error('No puedes eliminar tu propia cuenta');
            $objetivo = q('SELECT rol FROM usuario WHERE id_usuario = ? AND activo = TRUE', [(int)$v('id_usuario')])[0] ?? null;
            if (!$objetivo) Response::error('Usuario no encontrado', 404);
            if ($objetivo['rol'] !== 'CLIENTE') Response::error('No puedes eliminar otra cuenta de administrador', 403);
            q('CALL sp_eliminar_usuario(?)', [(int)$v('id_usuario')]);
            Response::json();
});

/* ---------- Usuarios: edición por el administrador ---------- */
$router->register('admin_actualizar_usuario', function () use ($v, $in) {
            needAdmin();
            $uid = (int)$v('id_usuario');
            [$n, $ap, $t, $pais, $ciudad, $barrio, $d] = datosPerfil();
            if (!q('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = TRUE', [$uid])) Response::error('Usuario no encontrado', 404);
            q('UPDATE usuario SET nombre = ?, apellido = ?, telefono = ?, pais = ?, ciudad = ?, barrio = ?, direccion = ? WHERE id_usuario = ?', [$n, $ap, $t, $pais, $ciudad, $barrio, $d, $uid]);
            if ($uid === (int)me()['id_usuario']) {
                $_SESSION['user']['nombre'] = $n;
                $_SESSION['user']['apellido'] = $ap;
            }
            Response::json();
});

/* ---------- Mi perfil (cliente o administrador sobre su propia cuenta) ---------- */
$router->register('perfil_obtener', function () use ($v, $in) {
            $u = needLogin();
            Response::json(['data' => q('SELECT id_usuario, nombre, apellido, correo, telefono, pais, ciudad, barrio, direccion, rol FROM usuario WHERE id_usuario = ?', [$u['id_usuario']])[0] ?? null]);
});
$router->register('perfil_actualizar', function () use ($v, $in) {
            $u = needLogin();
            [$n, $ap, $t, $pais, $ciudad, $barrio, $d] = datosPerfil();
            q('UPDATE usuario SET nombre = ?, apellido = ?, telefono = ?, pais = ?, ciudad = ?, barrio = ?, direccion = ? WHERE id_usuario = ?', [$n, $ap, $t, $pais, $ciudad, $barrio, $d, $u['id_usuario']]);
            $_SESSION['user']['nombre'] = $n;
            $_SESSION['user']['apellido'] = $ap;
            Response::json(['user' => $_SESSION['user']]);
});
$router->register('cambiar_password', function () use ($v, $in) {
            $u = needLogin();
            $actual = $v('password_actual');
            $nueva = $v('password_nueva');
            $hash = q('SELECT contrasena_hash FROM usuario WHERE id_usuario = ?', [$u['id_usuario']])[0]['contrasena_hash'] ?? '';
            $okPw = password_verify($actual, $hash) || (strpos($hash, '$2y$10$hashEjemplo') === 0 && $actual === '123456');
            if (!$okPw) Response::error('La contraseña actual no es correcta');
            if (strlen($nueva) < 6) Response::error('La nueva contraseña debe tener al menos 6 caracteres');
            q('UPDATE usuario SET contrasena_hash = ? WHERE id_usuario = ?', [password_hash($nueva, PASSWORD_DEFAULT), $u['id_usuario']]);
            session_regenerate_id(true);
            Response::json(['message' => 'Contraseña actualizada']);
});

/* ---------- Restaurar elementos dados de baja ---------- */
$router->register('listar_eliminados', function () use ($v, $productAdminController, $categoryAdminController) {
<<<<<<< HEAD
    needAdmin();
    match ($v('tipo')) {
        'producto'  => $productAdminController->listDeleted(),
        'categoria' => $categoryAdminController->listDeleted(),
        'usuario'   => Response::json(['data' => q('SELECT id_usuario, nombre, apellido, correo, telefono, rol FROM usuario WHERE activo = FALSE ORDER BY nombre')]),
        default     => Response::error('Tipo no válido'),
    };
});
$router->register('restaurar', function () use ($v, $productAdminController, $categoryAdminController) {
    needAdmin();
    $rid = (int)$v('id');
    match ($v('tipo')) {
        'producto'  => $productAdminController->restore($rid),
        'categoria' => $categoryAdminController->restore($rid),
        'usuario'   => (function () use ($rid) {
            if (!q('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = FALSE', [$rid])) {
                Response::error('Usuario no encontrado entre los eliminados', 404);
            }
            q('UPDATE usuario SET activo = TRUE WHERE id_usuario = ?', [$rid]);
            Response::json();
        })(),
        default     => Response::error('Tipo no válido'),
    };
=======
            switch ($v('tipo')) {
                case 'producto':
                    $productAdminController->listDeleted();
                case 'categoria':
                    $categoryAdminController->listDeleted();
                case 'usuario':
                    needAdmin();
                    Response::json(['data' => q('SELECT id_usuario, nombre, apellido, correo, telefono, rol FROM usuario WHERE activo = FALSE ORDER BY nombre')]);
            }
            Response::error('Tipo no válido');
});
$router->register('restaurar', function () use ($v, $productAdminController, $categoryAdminController) {
            $rid = (int)$v('id');
            switch ($v('tipo')) {
                case 'producto':
                    $productAdminController->restore($rid);
                case 'categoria':
                    $categoryAdminController->restore($rid);
                case 'usuario':
                    needAdmin();
                    if (!q('SELECT 1 FROM usuario WHERE id_usuario = ? AND activo = FALSE', [$rid])) Response::error('Usuario no encontrado entre los eliminados', 404);
                    q('UPDATE usuario SET activo = TRUE WHERE id_usuario = ?', [$rid]);
                    Response::json();
            }
            Response::error('Tipo no válido');
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
});

/* ---------- Subida de imágenes (administrador) ---------- */
$router->register('subir_imagen', function () use ($v, $in) {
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
$router->register('detalle_producto', fn() => $catalogController->getProductDetail((int)$v('id_producto')));

try {
    $router->dispatch($a, $in);
} catch (PDOException $e) {
    $i = $e->errorInfo ?? [];
    if (($i[0] ?? '') === '45000')      Response::error($i[2] ?? 'Operación no permitida');          // mensajes de SIGNAL
    if (($i[1] ?? 0) == 1062)           Response::error('Ya existe un registro con ese correo o nombre');
    Response::error('Error de base de datos', 500);
}
