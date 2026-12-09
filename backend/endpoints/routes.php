<?php

declare(strict_types=1);

/**
 * Registro de rutas de la API principal sobre Router y Container.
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
use App\Core\Response;
use App\Core\Router;
use App\Services\AuthService;
use App\Services\GeoProviderInterface;
use App\Services\ImageStorageInterface;

return static function (Router $router, Container $container, array $input): void {
    $v = static fn(string $key, mixed $default = ''): string =>
        isset($input[$key]) ? trim((string) $input[$key]) : (string) $default;

    $router->registerMany([
        'obtener_tienda'             => static fn() => $container->get(StoreController::class)->getPublic(),
        'listar_catalogo'            => static fn() => $container->get(CatalogController::class)->listCatalog(),
        'obtener_vista_catalogo'     => static fn() => $container->get(CatalogController::class)->getCatalogView(),
        'obtener_destacados'         => static fn() => $container->get(CatalogController::class)->getFeatured(),
        'buscar_productos'           => static fn() => $container->get(CatalogController::class)->searchProducts($v('q')),
        'listar_categorias'          => static fn() => $container->get(CatalogController::class)->listCategories(),
        'detalle_producto'           => static fn() => $container->get(CatalogController::class)->getProductDetail((int) $v('id_producto')),
        'obtener_paises'             => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCountries()]),
        'obtener_ciudades'           => static fn() => Response::json(['data' => $container->get(GeoProviderInterface::class)->getCities($v('pais'), $v('q'))]),

        // Sesión y recuperación
        'solicitar_recuperacion'     => static fn() => $container->get(AuthController::class)->solicitarRecuperacion($input),
        'restablecer_password'       => static fn() => $container->get(AuthController::class)->restablecerPassword($input),
        'sesion'                     => static fn() => $container->get(AuthController::class)->sesion(),
        'logout'                     => static fn() => $container->get(AuthController::class)->logout(),
        'forgot_password'            => static fn() => $container->get(AuthController::class)->forgotPassword($input),
        'reset_password'             => static fn() => $container->get(AuthController::class)->resetPassword($input),
        'login'                      => static fn() => $container->get(AuthController::class)->login($input),
        'registrar'                  => static fn() => $container->get(AuthController::class)->registrar($input),

        // Carrito y pedidos del cliente
        'agregar_carrito'            => static fn() => $container->get(CartController::class)->add($input),
        'ver_carrito'                => static fn() => $container->get(CartController::class)->view(),
        'actualizar_carrito'         => static fn() => $container->get(CartController::class)->update($input),
        'vaciar_carrito'             => static fn() => $container->get(CartController::class)->clear(),
        'pedidos_usuario'            => static fn() => $container->get(OrderController::class)->listUserOrders(),
        'detalle_pedido'             => static fn() => $container->get(OrderController::class)->detail($input),
        'confirmar_pedido'           => static fn() => $container->get(OrderController::class)->confirm($input),
        'cancelar_pedido'            => static fn() => $container->get(OrderController::class)->cancel($input),

        // Billetera digital
        'saldo_digital'              => static fn() => $container->get(WalletController::class)->saldo(),
        'recargar_saldo'             => static fn() => $container->get(WalletController::class)->recargar($input),
        'movimientos_saldo'          => static fn() => $container->get(WalletController::class)->movimientos(),
        'obtener_comprobante'        => static fn() => $container->get(WalletController::class)->comprobante($input),

        // Administración
        'admin_productos'            => static fn() => $container->get(ProductAdminController::class)->listAdmin(),
        'obtener_producto'           => static fn() => $container->get(ProductAdminController::class)->getProduct((int) $v('id_producto')),
        'crear_producto'             => static fn() => $container->get(ProductAdminController::class)->create($input),
        'actualizar_producto'        => static fn() => $container->get(ProductAdminController::class)->update($input),
        'eliminar_producto'          => static fn() => $container->get(ProductAdminController::class)->delete((int) $v('id_producto')),
        'actualizar_stock'           => static fn() => $container->get(ProductAdminController::class)->updateStock($v('nombre_producto'), (int) $v('nuevo_stock')),
        'crear_categoria'            => static fn() => $container->get(CategoryAdminController::class)->create($input),
        'actualizar_categoria'       => static fn() => $container->get(CategoryAdminController::class)->update($input),
        'eliminar_categoria'         => static fn() => $container->get(CategoryAdminController::class)->delete((int) $v('id_categoria')),
        'admin_pedidos'              => static fn() => $container->get(OrderController::class)->listAdmin(),
        'cambiar_estado_pedido'      => static fn() => $container->get(OrderController::class)->changeStatus($input),
        'tienda_admin'               => static fn() => $container->get(StoreController::class)->getAdmin(),
        'guardar_tienda'             => static fn() => $container->get(StoreController::class)->save($input),
        'listar_usuarios'            => static fn() => $container->get(UserAdminController::class)->listar(),
        'cambiar_rol'                => static fn() => $container->get(UserAdminController::class)->cambiarRol($input),
        'eliminar_usuario'           => static fn() => $container->get(UserAdminController::class)->eliminar($input),
        'admin_actualizar_usuario'   => static fn() => $container->get(UserAdminController::class)->actualizar($input),

        // Perfil propio
        'perfil_obtener'             => static fn() => $container->get(ProfileController::class)->obtener(),
        'perfil_actualizar'          => static fn() => $container->get(ProfileController::class)->actualizar($input),
        'cambiar_password'           => static fn() => $container->get(ProfileController::class)->cambiarPassword($input),

        // Eliminados y restauración
        'listar_eliminados' => static function () use ($v, $container): void {
            $container->get(AuthService::class)->needAdmin();
            match ($v('tipo')) {
                'producto'  => $container->get(ProductAdminController::class)->listDeleted(),
                'categoria' => $container->get(CategoryAdminController::class)->listDeleted(),
                'usuario'   => Response::json(['data' => $container->get(UserAdminController::class)->listarEliminados()]),
                default     => Response::error('Tipo no válido'),
            };
        },
        'restaurar' => static function () use ($v, $container): void {
            $container->get(AuthService::class)->needAdmin();
            $id = (int) $v('id');
            match ($v('tipo')) {
                'producto'  => $container->get(ProductAdminController::class)->restore($id),
                'categoria' => $container->get(CategoryAdminController::class)->restore($id),
                'usuario'   => (function () use ($container, $id): never {
                    $container->get(UserAdminController::class)->restaurar($id);
                    Response::json();
                })(),
                default     => Response::error('Tipo no válido'),
            };
        },

        // Subida de imágenes
        'subir_imagen' => static function () use ($v, $container): void {
            $container->get(AuthService::class)->needAdmin();
            $ruta = $container->get(ImageStorageInterface::class)->store($_FILES['archivo'] ?? null, $v('destino', 'logo'));
            Response::json(['ruta' => $ruta]);
        },
    ]);
};
