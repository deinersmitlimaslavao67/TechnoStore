<?php

declare(strict_types=1);

/**
 * Registro de rutas de la API principal sobre Router, Container, Request y Middlewares.
 */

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
use App\Core\Container;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\GeoProviderInterface;
use App\Services\ImageStorageInterface;
use App\Services\TrashService;

return static function (Router $router, Container $container, Request $request): void {
    $input   = $request->all();
    $v       = static fn(string $key, mixed $default = ''): string => $request->input($key, $default);
    $csrf    = $container->get(CsrfMiddleware::class);
    $authMw  = $container->get(AuthMiddleware::class);
    $adminMw = $container->get(AdminMiddleware::class);

    // Rutas públicas GET
    $router->registerMany([
        'csrf_token'             => static fn() => Response::json(['csrf_token' => $csrf->token()]),
        'obtener_tienda'         => static fn() => $container->get(StoreController::class)->getPublic($request),
        'listar_catalogo'        => static fn() => $container->get(CatalogController::class)->listCatalog($request),
        'obtener_vista_catalogo' => static fn() => $container->get(CatalogController::class)->getCatalogView($request),
        'obtener_destacados'     => static fn() => $container->get(CatalogController::class)->getFeatured($request),
        'buscar_productos'       => static fn() => $container->get(CatalogController::class)->searchProducts($request),
        'listar_categorias'      => static fn() => $container->get(CatalogController::class)->listCategories($request),
        'detalle_producto'       => static fn() => $container->get(CatalogController::class)->getProductDetail($request),
        'obtener_paises'         => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCountries()]),
        'obtener_ciudades'       => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCities($v('pais'), $v('q'))]),
        'sesion'                 => static fn() => $container->get(AuthController::class)->sesion(),
    ], ['GET']);

    // Rutas autenticadas GET
    $router->registerMany([
        'ver_carrito'         => static fn() => $container->get(CartController::class)->view(),
        'pedidos_usuario'     => static fn() => $container->get(OrderController::class)->listUserOrders(),
        'detalle_pedido'      => static fn() => $container->get(OrderController::class)->detail($input),
        'saldo_digital'       => static fn() => $container->get(WalletController::class)->saldo(),
        'movimientos_saldo'   => static fn() => $container->get(WalletController::class)->movimientos(),
        'obtener_comprobante' => static fn() => $container->get(WalletController::class)->comprobante($input),
        'perfil_obtener'      => static fn() => $container->get(ProfileController::class)->obtener(),
    ], ['GET'], [$authMw]);

    // Rutas administrativas GET
    $router->registerMany([
        'admin_productos'   => static fn() => $container->get(ProductAdminController::class)->listAdmin($request),
        'obtener_producto'  => static fn() => $container->get(ProductAdminController::class)->getProduct($request),
        'admin_pedidos'     => static fn() => $container->get(OrderController::class)->listAdmin(),
        'tienda_admin'      => static fn() => $container->get(StoreController::class)->getAdmin($request),
        'listar_usuarios'   => static fn() => $container->get(UserAdminController::class)->listar(),
        'listar_eliminados' => static fn() => Response::json(['data' => $container->get(TrashService::class)->listDeleted($v('tipo'))]),
    ], ['GET'], [$adminMw]);

    // Rutas públicas POST (protegidas con CSRF)
    $router->registerMany([
        'logout'          => static fn() => $container->get(AuthController::class)->logout(),
        'forgot_password' => static fn() => $container->get(AuthController::class)->forgotPassword($input),
        'reset_password'  => static fn() => $container->get(AuthController::class)->resetPassword($input),
        'login'           => static fn() => $container->get(AuthController::class)->login($input),
        'registrar'       => static fn() => $container->get(AuthController::class)->registrar($input),
    ], ['POST'], [$csrf]);

    // Rutas autenticadas POST (protegidas con CSRF + AuthMiddleware/SessionGuard)
    $router->registerMany([
        'agregar_carrito'    => static fn() => $container->get(CartController::class)->add($input),
        'actualizar_carrito' => static fn() => $container->get(CartController::class)->update($input),
        'vaciar_carrito'     => static fn() => $container->get(CartController::class)->clear(),
        'confirmar_pedido'   => static fn() => $container->get(OrderController::class)->confirm($input),
        'cancelar_pedido'    => static fn() => $container->get(OrderController::class)->cancel($input),
        'recargar_saldo'     => static fn() => $container->get(WalletController::class)->recargar($input),
        'perfil_actualizar'  => static fn() => $container->get(ProfileController::class)->actualizar($input),
        'cambiar_password'   => static fn() => $container->get(ProfileController::class)->cambiarPassword($input),
    ], ['POST'], [$csrf, $authMw]);

    // Rutas administrativas POST (protegidas con CSRF + AdminMiddleware/SessionGuard)
    $router->registerMany([
        'crear_producto'           => static fn() => $container->get(ProductAdminController::class)->create($request),
        'actualizar_producto'      => static fn() => $container->get(ProductAdminController::class)->update($request),
        'eliminar_producto'        => static fn() => $container->get(ProductAdminController::class)->delete($request),
        'actualizar_stock'         => static fn() => $container->get(ProductAdminController::class)->updateStock($request),
        'crear_categoria'          => static fn() => $container->get(CategoryAdminController::class)->create($request),
        'actualizar_categoria'     => static fn() => $container->get(CategoryAdminController::class)->update($request),
        'eliminar_categoria'       => static fn() => $container->get(CategoryAdminController::class)->delete($request),
        'cambiar_estado_pedido'    => static fn() => $container->get(OrderController::class)->changeStatus($input),
        'guardar_tienda'           => static fn() => $container->get(StoreController::class)->save($request),
        'cambiar_rol'              => static fn() => $container->get(UserAdminController::class)->cambiarRol($input),
        'eliminar_usuario'         => static fn() => $container->get(UserAdminController::class)->eliminar($input),
        'admin_actualizar_usuario' => static fn() => $container->get(UserAdminController::class)->actualizar($input),
        'restaurar'                => static function () use ($v, $container): void {
            $container->get(TrashService::class)->restore($v('tipo'), (int) $v('id'));
            Response::json();
        },
        'subir_imagen' => static function () use ($v, $container, $request): void {
            $ruta = $container->get(ImageStorageInterface::class)->store($request->file('archivo'), $v('destino', 'logo'));
            Response::json(['ruta' => $ruta]);
        },
    ], ['POST'], [$csrf, $adminMw]);
};
