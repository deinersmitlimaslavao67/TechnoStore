<?php

declare(strict_types=1);

/**
 * Tabla declarativa de rutas de la API principal (sin closures ni lógica de negocio).
 * Los controladores y middlewares se resuelven por referencia de clase vía Container.
 */

use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CategoryAdminController;
use App\Controllers\CsrfController;
use App\Controllers\GeoController;
use App\Controllers\OrderController;
use App\Controllers\ProductAdminController;
use App\Controllers\ProfileController;
use App\Controllers\StoreController;
use App\Controllers\TrashController;
use App\Controllers\UploadController;
use App\Controllers\UserAdminController;
use App\Controllers\WalletController;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Router;

return static function (Router $router): void {
    // Rutas públicas GET
    $router->registerMany([
        'csrf_token'             => [CsrfController::class, 'token'],
        'obtener_tienda'         => [StoreController::class, 'getPublic'],
        'listar_catalogo'        => [CatalogController::class, 'listCatalog'],
        'obtener_vista_catalogo' => [CatalogController::class, 'getCatalogView'],
        'obtener_destacados'     => [CatalogController::class, 'getFeatured'],
        'buscar_productos'       => [CatalogController::class, 'searchProducts'],
        'listar_categorias'      => [CatalogController::class, 'listCategories'],
        'detalle_producto'       => [CatalogController::class, 'getProductDetail'],
        'obtener_paises'         => [GeoController::class, 'countries'],
        'obtener_ciudades'       => [GeoController::class, 'cities'],
        'sesion'                 => [AuthController::class, 'sesion'],
    ], ['GET']);

    // Rutas autenticadas GET
    $router->registerMany([
        'ver_carrito'         => [CartController::class, 'view'],
        'pedidos_usuario'     => [OrderController::class, 'listUserOrders'],
        'detalle_pedido'      => [OrderController::class, 'detail'],
        'saldo_digital'       => [WalletController::class, 'saldo'],
        'movimientos_saldo'   => [WalletController::class, 'movimientos'],
        'obtener_comprobante' => [WalletController::class, 'comprobante'],
        'perfil_obtener'      => [ProfileController::class, 'obtener'],
    ], ['GET'], [AuthMiddleware::class]);

    // Rutas administrativas GET
    $router->registerMany([
        'admin_productos'   => [ProductAdminController::class, 'listAdmin'],
        'obtener_producto'  => [ProductAdminController::class, 'getProduct'],
        'admin_pedidos'     => [OrderController::class, 'listAdmin'],
        'tienda_admin'      => [StoreController::class, 'getAdmin'],
        'listar_usuarios'   => [UserAdminController::class, 'listar'],
        'listar_eliminados' => [TrashController::class, 'listDeleted'],
    ], ['GET'], [AdminMiddleware::class]);

    // Rutas públicas POST (protegidas con CSRF)
    $router->registerMany([
        'logout'          => [AuthController::class, 'logout'],
        'forgot_password' => [AuthController::class, 'forgotPassword'],
        'reset_password'  => [AuthController::class, 'resetPassword'],
        'login'           => [AuthController::class, 'login'],
        'registrar'       => [AuthController::class, 'registrar'],
    ], ['POST'], [CsrfMiddleware::class]);

    // Rutas autenticadas POST (protegidas con CSRF + AuthMiddleware/SessionGuard)
    $router->registerMany([
        'agregar_carrito'    => [CartController::class, 'add'],
        'actualizar_carrito' => [CartController::class, 'update'],
        'vaciar_carrito'     => [CartController::class, 'clear'],
        'confirmar_pedido'   => [OrderController::class, 'confirm'],
        'cancelar_pedido'    => [OrderController::class, 'cancel'],
        'recargar_saldo'     => [WalletController::class, 'recargar'],
        'perfil_actualizar'  => [ProfileController::class, 'actualizar'],
        'cambiar_password'   => [ProfileController::class, 'cambiarPassword'],
    ], ['POST'], [CsrfMiddleware::class, AuthMiddleware::class]);

    // Rutas administrativas POST (protegidas con CSRF + AdminMiddleware/SessionGuard)
    $router->registerMany([
        'crear_producto'           => [ProductAdminController::class, 'create'],
        'actualizar_producto'      => [ProductAdminController::class, 'update'],
        'eliminar_producto'        => [ProductAdminController::class, 'delete'],
        'actualizar_stock'         => [ProductAdminController::class, 'updateStock'],
        'crear_categoria'          => [CategoryAdminController::class, 'create'],
        'actualizar_categoria'     => [CategoryAdminController::class, 'update'],
        'eliminar_categoria'       => [CategoryAdminController::class, 'delete'],
        'cambiar_estado_pedido'    => [OrderController::class, 'changeStatus'],
        'guardar_tienda'           => [StoreController::class, 'save'],
        'cambiar_rol'              => [UserAdminController::class, 'cambiarRol'],
        'eliminar_usuario'         => [UserAdminController::class, 'eliminar'],
        'admin_actualizar_usuario' => [UserAdminController::class, 'actualizar'],
        'restaurar'                => [TrashController::class, 'restore'],
        'subir_imagen'             => [UploadController::class, 'storeImage'],
    ], ['POST'], [CsrfMiddleware::class, AdminMiddleware::class]);
};
