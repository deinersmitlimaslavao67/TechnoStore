<?php

declare(strict_types=1);

/**
 * Registro de rutas de la API principal sobre Router, Container y Request.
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
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Domain\Exception\ValidationException;
use App\Services\AuthService;
use App\Services\GeoProviderInterface;
use App\Services\ImageStorageInterface;

return static function (Router $router, Container $container, Request $request): void {
    $input = $request->all();
    $v = static fn(string $key, mixed $default = ''): string => $request->input($key, $default);

    $router->registerMany([
        'obtener_tienda'         => static fn() => $container->get(StoreController::class)->getPublic(),
        'listar_catalogo'        => static fn() => $container->get(CatalogController::class)->listCatalog(),
        'obtener_vista_catalogo' => static fn() => $container->get(CatalogController::class)->getCatalogView(),
        'obtener_destacados'     => static fn() => $container->get(CatalogController::class)->getFeatured(),
        'buscar_productos'       => static fn() => $container->get(CatalogController::class)->searchProducts($v('q')),
        'listar_categorias'      => static fn() => $container->get(CatalogController::class)->listCategories(),
        'detalle_producto'       => static fn() => $container->get(CatalogController::class)->getProductDetail((int) $v('id_producto')),
        'obtener_paises'         => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCountries()]),
        'obtener_ciudades'       => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCities($v('pais'), $v('q'))]),
        'sesion'                 => static fn() => $container->get(AuthController::class)->sesion(),
        'ver_carrito'            => static fn() => $container->get(CartController::class)->view(),
        'pedidos_usuario'        => static fn() => $container->get(OrderController::class)->listUserOrders(),
        'detalle_pedido'         => static fn() => $container->get(OrderController::class)->detail($input),
        'saldo_digital'          => static fn() => $container->get(WalletController::class)->saldo(),
        'movimientos_saldo'      => static fn() => $container->get(WalletController::class)->movimientos(),
        'obtener_comprobante'    => static fn() => $container->get(WalletController::class)->comprobante($input),
        'admin_productos'        => static fn() => $container->get(ProductAdminController::class)->listAdmin(),
        'obtener_producto'       => static fn() => $container->get(ProductAdminController::class)->getProduct((int) $v('id_producto')),
        'admin_pedidos'          => static fn() => $container->get(OrderController::class)->listAdmin(),
        'tienda_admin'           => static fn() => $container->get(StoreController::class)->getAdmin(),
        'listar_usuarios'        => static fn() => $container->get(UserAdminController::class)->listar(),
        'perfil_obtener'         => static fn() => $container->get(ProfileController::class)->obtener(),
        'listar_eliminados'      => static function () use ($v, $container): void {
            $container->get(AuthService::class)->needAdmin();
            match ($v('tipo')) {
                'producto'  => $container->get(ProductAdminController::class)->listDeleted(),
                'categoria' => $container->get(CategoryAdminController::class)->listDeleted(),
                'usuario'   => Response::json(['data' => $container->get(UserAdminController::class)->listarEliminados()]),
                default     => throw new ValidationException('Tipo no válido'),
            };
        },
    ], ['GET']);

    $router->registerMany([
        // Sesión y recuperación
        'solicitar_recuperacion'   => static fn() => $container->get(AuthController::class)->solicitarRecuperacion($input),
        'restablecer_password'     => static fn() => $container->get(AuthController::class)->restablecerPassword($input),
        'logout'                   => static fn() => $container->get(AuthController::class)->logout(),
        'forgot_password'          => static fn() => $container->get(AuthController::class)->forgotPassword($input),
        'reset_password'           => static fn() => $container->get(AuthController::class)->resetPassword($input),
        'login'                    => static fn() => $container->get(AuthController::class)->login($input),
        'registrar'                => static fn() => $container->get(AuthController::class)->registrar($input),

        // Carrito y pedidos del cliente
        'agregar_carrito'          => static fn() => $container->get(CartController::class)->add($input),
        'actualizar_carrito'       => static fn() => $container->get(CartController::class)->update($input),
        'vaciar_carrito'           => static fn() => $container->get(CartController::class)->clear(),
        'confirmar_pedido'         => static fn() => $container->get(OrderController::class)->confirm($input),
        'cancelar_pedido'          => static fn() => $container->get(OrderController::class)->cancel($input),

        // Billetera digital
        'recargar_saldo'           => static fn() => $container->get(WalletController::class)->recargar($input),

        // Administración
        'crear_producto'           => static fn() => $container->get(ProductAdminController::class)->create($input),
        'actualizar_producto'      => static fn() => $container->get(ProductAdminController::class)->update($input),
        'eliminar_producto'        => static fn() => $container->get(ProductAdminController::class)->delete((int) $v('id_producto')),
        'actualizar_stock'         => static fn() => $container->get(ProductAdminController::class)->updateStock($v('nombre_producto'), (int) $v('nuevo_stock')),
        'crear_categoria'          => static fn() => $container->get(CategoryAdminController::class)->create($input),
        'actualizar_categoria'     => static fn() => $container->get(CategoryAdminController::class)->update($input),
        'eliminar_categoria'       => static fn() => $container->get(CategoryAdminController::class)->delete((int) $v('id_categoria')),
        'cambiar_estado_pedido'    => static fn() => $container->get(OrderController::class)->changeStatus($input),
        'guardar_tienda'           => static fn() => $container->get(StoreController::class)->save($input),
        'cambiar_rol'              => static fn() => $container->get(UserAdminController::class)->cambiarRol($input),
        'eliminar_usuario'         => static fn() => $container->get(UserAdminController::class)->eliminar($input),
        'admin_actualizar_usuario' => static fn() => $container->get(UserAdminController::class)->actualizar($input),

        // Perfil propio
        'perfil_actualizar'        => static fn() => $container->get(ProfileController::class)->actualizar($input),
        'cambiar_password'         => static fn() => $container->get(ProfileController::class)->cambiarPassword($input),

        // Restauración
        'restaurar' => static function () use ($v, $container): void {
            $container->get(AuthService::class)->needAdmin();
            $id = (int) $v('id');
            match ($v('tipo')) {
                'producto'  => $container->get(ProductAdminController::class)->restore($id),
                'categoria' => $container->get(CategoryAdminController::class)->restore($id),
                'usuario'   => (function () use ($container, $id): void {
                    $container->get(UserAdminController::class)->restaurar($id);
                    Response::json();
                })(),
                default     => throw new ValidationException('Tipo no válido'),
            };
        },

        // Subida de imágenes
        'subir_imagen' => static function () use ($v, $container, $request): void {
            $container->get(AuthService::class)->needAdmin();
            $ruta = $container->get(ImageStorageInterface::class)->store($request->file('archivo'), $v('destino', 'logo'));
            Response::json(['ruta' => $ruta]);
        },
    ], ['POST']);
};
