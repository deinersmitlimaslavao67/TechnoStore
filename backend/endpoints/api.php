<?php
// API de la tienda: usa procedimientos almacenados y vistas de MySQL.
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../services/mailer.php';   // notificaciones por correo

use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Controllers\UserAdminController;
use App\Controllers\WalletController;
use App\Core\Database;
use App\Core\Response;
use App\Core\Router;
use App\Services\AuthService;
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

function cartId(int $uid)
{
    return q("SELECT id_pedido FROM pedido WHERE id_usuario = ? AND estado = 'CARRITO' ORDER BY id_pedido DESC LIMIT 1", [$uid])[0]['id_pedido'] ?? null;
}

// Total del pedido con los precios ya congelados (detalle_pedido.precio_unitario)
function totalPedido(int $idPedido): float
{
    return (float)(q('SELECT COALESCE(SUM(cantidad * precio_unitario), 0) AS t FROM detalle_pedido WHERE id_pedido = ?', [$idPedido])[0]['t'] ?? 0);
}

$in = $_POST + $_GET;
$a  = $in['action'] ?? '';
$v  = fn(string $k, $d = '') => isset($in[$k]) ? trim((string)$in[$k]) : $d;

// Ruta de imagen segura: relativa (img/logo.png) o URL http(s), sin comillas, paréntesis ni espacios
function urlSegura(string $s): bool
{
    return mb_strlen($s) <= 255 && (
        preg_match('#^https?://[^\s"\'()<>\\\\]+$#i', $s) === 1 ||
        preg_match('#^(?!/)[A-Za-z0-9_\-./%]+$#', $s) === 1
    );
}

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

$router = new Router();

$router->register('obtener_tienda', function () use ($v, $in) {
            Response::json(['data' => q('SELECT nombre_tienda, descripcion_tienda, logo_url, banner_url, color_primario, color_secundario,
                                                         correo_contacto, telefono_contacto
                                                  FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1')[0] ?? null]);
});
$router->register('listar_catalogo', function () use ($v, $in) {
            Response::json(['data' => q("SELECT p.id_producto, p.nombre, p.marca, c.nombre AS categoria,
                                     p.precio, p.stock, p.imagen_url, p.destacado
                              FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                              WHERE p.activo = TRUE AND c.activa = TRUE
                              ORDER BY p.destacado DESC, c.nombre, p.nombre")]);
});
$router->register('obtener_vista_catalogo', function () use ($v, $in) {
            Response::json(['data' => q("SELECT p.id_producto, p.nombre, p.marca, p.descripcion, p.especificaciones,
                                     p.precio, p.stock, p.imagen_url, p.destacado,
                                     c.id_categoria, c.nombre AS categoria
                              FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                              WHERE p.activo = TRUE AND c.activa = TRUE
                              ORDER BY c.nombre, p.nombre")]);
});
$router->register('obtener_destacados', function () use ($v, $in) {
            Response::json(['data' => q("SELECT p.id_producto, p.nombre, p.marca, p.precio, p.imagen_url, c.nombre AS categoria
                              FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                              WHERE p.activo = TRUE AND c.activa = TRUE AND p.destacado = TRUE
                              ORDER BY c.nombre, p.nombre")]);
});
$router->register('buscar_productos', function () use ($v, $in) {
            $busqueda = '%' . $v('q') . '%';
            Response::json(['data' => q("SELECT p.id_producto, p.nombre, p.marca, c.nombre AS categoria,
                                     p.precio, p.stock, p.imagen_url, p.destacado
                              FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                              WHERE p.activo = TRUE AND c.activa = TRUE
                                AND (p.nombre LIKE ? OR p.marca LIKE ?)
                              ORDER BY p.nombre", [$busqueda, $busqueda])]);
});
$router->register('listar_categorias', function () use ($v, $in) {
            Response::json(['data' => q('CALL sp_listar_categorias()')]);
});
$router->register('obtener_paises', function () use ($v, $in) {
            Response::json(['data' => countryNames()]);
});
$router->register('obtener_ciudades', function () use ($v, $in) {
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
$router->register('saldo_digital', [WalletController::class, 'saldo']);
$router->register('recargar_saldo', [WalletController::class, 'recargar']);
$router->register('movimientos_saldo', [WalletController::class, 'movimientos']);
$router->register('obtener_comprobante', [WalletController::class, 'comprobante']);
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
            if (!in_array($mp, ['Tarjeta crédito', 'PSE', 'Nequi', 'Contraentrega', WalletService::METODO_DIGITAL], true)) Response::error('Elige un método de pago');
            $digital = ($mp === WalletService::METODO_DIGITAL);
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
                $mov = WalletService::moverSaldo((int)$u['id_usuario'], 'PAGO', $total, (int)$cid);
                return ['comprobante' => WalletService::emitirComprobante((int)$cid, (int)$u['id_usuario'], $mov['id'], $total), 'saldo' => $mov['saldo']];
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
$router->register('admin_productos', function () use ($v, $in) {
            needAdmin();
            Response::json(['data' => q('CALL sp_admin_listar_productos()')]);
});
$router->register('obtener_producto', function () use ($v, $in) {
            needAdmin();
            Response::json(['data' => q('CALL sp_obtener_producto(?)', [(int)$v('id_producto')])[0] ?? null]);
});
$guardarProducto = function () use ($v, $a) {
            needAdmin();
            if ($v('nombre') === '' || (float)$v('precio') < 0 || (int)$v('stock') < 0) Response::error('Revisa nombre, precio y stock');
            if ($v('imagen_url') !== '' && !urlSegura($v('imagen_url'))) Response::error('La imagen debe ser una ruta como img/foto.jpg o una URL http(s) sin espacios');
            $f = [
                (int)$v('id_categoria'),
                $v('nombre'),
                $v('marca') ?: null,
                $v('descripcion') ?: null,
                $v('especificaciones') ?: null,
                $v('precio', '0'),
                (int)$v('stock'),
                $v('imagen_url') ?: null,
                $v('destacado') ? 1 : 0
            ];
            if ($a === 'crear_producto') {
                q('CALL sp_crear_producto(?,?,?,?,?,?,?,?,?)', $f);
            } else {
                q('CALL sp_actualizar_producto(?,?,?,?,?,?,?,?,?,?)', array_merge([(int)$v('id_producto')], $f));
            }
            Response::json();
};
$router->register('crear_producto', $guardarProducto);
$router->register('actualizar_producto', $guardarProducto);
$router->register('eliminar_producto', function () use ($v, $in) {
            needAdmin();
            q('CALL sp_eliminar_producto(?)', [(int)$v('id_producto')]);
            Response::json();
});
$router->register('actualizar_stock', function () use ($v, $in) {
            needAdmin();
            q('CALL sp_actualizar_stock(?,?)', [$v('nombre_producto'), (int)$v('nuevo_stock')]);
            Response::json();
});
$router->register('crear_categoria', function () use ($v, $in) {
            needAdmin();
            if ($v('nombre') === '') Response::error('El nombre es obligatorio');
            q('CALL sp_crear_categoria(?,?)', [$v('nombre'), $v('descripcion') ?: null]);
            Response::json();
});
$router->register('actualizar_categoria', function () use ($v, $in) {
            needAdmin();
            if ($v('nombre') === '') Response::error('El nombre es obligatorio');
            q('CALL sp_actualizar_categoria(?,?,?)', [(int)$v('id_categoria'), $v('nombre'), $v('descripcion') ?: null]);
            Response::json();
});
$router->register('eliminar_categoria', function () use ($v, $in) {
            needAdmin();
            q('CALL sp_eliminar_categoria(?)', [(int)$v('id_categoria')]);
            Response::json();
});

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
                    WalletService::reembolsarPedido($id);   // si se pagó con dinero digital, devuelve el saldo
                }
                q('UPDATE pedido SET estado = ? WHERE id_pedido = ?', [$nuevo, $id]);
            });
            $correoEnviado = notificarPedido($id);
            Response::json(['correo_enviado' => $correoEnviado]);
});

/* ----- Personalización de la tienda ----- */
$router->register('tienda_admin', function () use ($v, $in) {
            needAdmin();
            Response::json(['data' => q('SELECT * FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1')[0] ?? null]);
});
$router->register('guardar_tienda', function () use ($v, $in) {
            $u = needAdmin();
            $nom = $v('nombre_tienda');
            $c1 = $v('color_primario');
            $c2 = $v('color_secundario');
            $mail = $v('correo_contacto');
            $tel = $v('telefono_contacto');
            $logo = $v('logo_url');
            $ban = $v('banner_url');
            if ($nom === '' || mb_strlen($nom) > 80) Response::error('El nombre de la tienda es obligatorio (máx. 80 caracteres)');
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c1) || !preg_match('/^#[0-9a-fA-F]{6}$/', $c2)) Response::error('Los colores deben tener formato #RRGGBB');
            if ($mail !== '' && (!filter_var($mail, FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 120)) Response::error('Correo de contacto no válido');
            if (mb_strlen($tel) > 20) Response::error('El teléfono de contacto es demasiado largo (máx. 20)');
            foreach ([$logo, $ban] as $img)
                if ($img !== '' && !urlSegura($img)) Response::error('Las imágenes deben ser una ruta como img/logo.png o una URL http(s) sin espacios');
            $vals = [$nom, $logo ?: null, $c1, $c2, $ban ?: null, $v('descripcion_tienda') ?: null, $mail ?: null, $tel ?: null, $u['id_usuario']];
            /* Cada guardado crea una personalización nueva (relación 1:N con USUARIO); la tienda aplica la más reciente */
            q('INSERT INTO personalizacion_tienda (nombre_tienda, logo_url, color_primario, color_secundario, banner_url,
                                descripcion_tienda, correo_contacto, telefono_contacto, id_usuario) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
            Response::json();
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
$router->register('listar_eliminados', function () use ($v, $in) {
            needAdmin();
            switch ($v('tipo')) {
                case 'producto':
                    Response::json(['data' => q('SELECT p.id_producto, p.id_categoria, p.nombre, p.marca, c.nombre AS categoria, c.activa AS cat_activa, p.precio, p.stock, p.imagen_url
                                                   FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria WHERE p.activo = FALSE ORDER BY p.nombre')]);
                case 'categoria':
                    Response::json(['data' => q('SELECT id_categoria, nombre, descripcion FROM categoria WHERE activa = FALSE ORDER BY nombre')]);
                case 'usuario':
                    Response::json(['data' => UserAdminController::listarEliminados()]);
            }
            Response::error('Tipo no válido');
});
$router->register('restaurar', function () use ($v, $in) {
            needAdmin();
            $rid = (int)$v('id');
            switch ($v('tipo')) {
                case 'producto':
                    $r = q('SELECT c.activa FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria WHERE p.id_producto = ? AND p.activo = FALSE', [$rid])[0] ?? null;
                    if (!$r) Response::error('Producto no encontrado entre los eliminados', 404);
                    if (!(int)$r['activa']) Response::error('Primero restaura la categoría de este producto');
                    q('UPDATE producto SET activo = TRUE WHERE id_producto = ?', [$rid]);
                    break;
                case 'categoria':
                    if (!q('SELECT 1 FROM categoria WHERE id_categoria = ? AND activa = FALSE', [$rid])) Response::error('Categoría no encontrada entre las eliminadas', 404);
                    q('UPDATE categoria SET activa = TRUE WHERE id_categoria = ?', [$rid]);
                    break;
                case 'usuario':
                    UserAdminController::restaurar($rid);
                    break;
                default:
                    Response::error('Tipo no válido');
            }
            Response::json();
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
$router->register('detalle_producto', function () use ($v, $in) {
            $r = q("SELECT p.id_producto, p.nombre, p.marca, p.descripcion, p.especificaciones,
                            p.precio, p.stock, p.imagen_url, p.destacado,
                            c.id_categoria, c.nombre AS categoria
                     FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                     WHERE p.id_producto = ? AND p.activo = TRUE AND c.activa = TRUE",
                    [(int)$v('id_producto')])[0] ?? null;
            $r ? Response::json(['data' => $r]) : Response::error('Este producto ya no está disponible', 404);
});

try {
    $router->dispatch($a, $in);
} catch (PDOException $e) {
    $i = $e->errorInfo ?? [];
    if (($i[0] ?? '') === '45000')      Response::error($i[2] ?? 'Operación no permitida');          // mensajes de SIGNAL
    if (($i[1] ?? 0) == 1062)           Response::error('Ya existe un registro con ese correo o nombre');
    Response::error('Error de base de datos', 500);
}
