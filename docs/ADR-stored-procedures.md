# ADR: Inventario y estrategia de Procedimientos Almacenados (Módulo C)

- **Estado:** Aceptado
- **Fecha:** 2026-12-09
- **Contexto:** Al introducir `BaseRepository`, `TransactionManager` y las implementaciones PDO en `backend/src/Repository/Pdo/`, el script `backend/database/bdcatalogo.sql` contiene **22 sentencias `CREATE PROCEDURE`**. Algunas siguen siendo invocadas desde PHP con lógica atómica o `SIGNAL SQLSTATE '45000'`, mientras que otras quedaron obsoletas al evolucionar el esquema (`precio_unitario`, campos de envío, personalización descendente, etc.).

## Inventario de los 22 procedimientos almacenados

| # | Procedimiento (`bdcatalogo.sql`) | Línea | Decisión | Destino / Ubicación actual |
|---|---|---|---|---|
| 1 | `sp_registrar_usuario` | 378 | Encapsulado en repositorio | `PdoUserRepository::register()` |
| 2 | `sp_crear_categoria` | 398 | Encapsulado en repositorio | `PdoCategoryRepository::create()` |
| 3 | `sp_crear_producto` | 414 | Encapsulado en repositorio | `PdoProductRepository::create()` |
| 4 | `sp_agregar_al_carrito` | 439 | Encapsulado en repositorio | `PdoCartRepository::addItem()` |
| 5 | `sp_actualizar_stock` | 496 | Encapsulado en repositorio | `PdoProductRepository::updateStock()` |
| 6 | `sp_login_usuario` | 530 | Encapsulado en repositorio | `PdoUserRepository::findForLogin()` |
| 7 | `sp_listar_catalogo` | 543 | Migrado a PHP | `PdoProductRepository::getCatalog()` |
| 8 | `sp_buscar_productos` (v1, sin imagen/destacado) | 557 | Migrado a PHP (sobrescrita en BD) | `PdoProductRepository::search()` |
| 9 | `sp_productos_por_categoria` | 576 | Migrado a PHP | Filtrado en `PdoProductRepository::getCatalog()` |
| 10 | `sp_pedidos_usuario` | 596 | Migrado a PHP (faltaban campos de envío) | `PdoOrderRepository::listByUser()` |
| 11 | `sp_buscar_productos` (v2) | 617 | Migrado a PHP | `PdoProductRepository::search()` |
| 12 | `sp_obtener_tienda` | 630 | Migrado a PHP (ordenaba ascendente en lugar de último registro) | `PdoStoreSettingsRepository::getPublic()` |
| 13 | `sp_listar_categorias` | 639 | Encapsulado en repositorio | `PdoCategoryRepository::listActive()` |
| 14 | `sp_actualizar_categoria` | 645 | Encapsulado en repositorio | `PdoCategoryRepository::update()` |
| 15 | `sp_eliminar_categoria` | 655 | Encapsulado en repositorio | `PdoCategoryRepository::softDelete()` |
| 16 | `sp_admin_listar_productos` | 666 | Encapsulado en repositorio | `PdoProductRepository::listAdmin()` |
| 17 | `sp_obtener_producto` | 675 | Encapsulado en repositorio | `PdoProductRepository::findAdminById()` |
| 18 | `sp_actualizar_producto` | 683 | Encapsulado en repositorio | `PdoProductRepository::update()` |
| 19 | `sp_eliminar_producto` | 703 | Encapsulado en repositorio | `PdoProductRepository::softDelete()` |
| 20 | `sp_listar_usuarios` | 711 | Migrado a PHP (faltaban `telefono`, `pais`, `ciudad`, `barrio`, `direccion`) | `PdoUserRepository::listActive()` |
| 21 | `sp_cambiar_rol` | 717 | Encapsulado en repositorio | `PdoUserRepository::changeRole()` |
| 22 | `sp_eliminar_usuario` | 727 | Encapsulado en repositorio | `PdoUserRepository::softDelete()` |

## Decisión

1. **Encapsular en repositorios PDO (15 procedimientos detrás de `PdoCartRepository`, `PdoProductRepository`, `PdoCategoryRepository` y `PdoUserRepository`):** Se mantienen los `CALL sp_*` ya activos en BD exclusivamente dentro de la capa de repositorios PDO para conservar la compatibilidad con el esquema actual, las restricciones `SIGNAL 45000` (como `sp_eliminar_categoria` y `sp_agregar_al_carrito`) y la atomicidad sin exponer llamadas SQL fuera de `Repository/Pdo/`.
2. **Mantener migrados a consultas SQL parametrizadas en PHP (7 definiciones):** Las consultas de catálogo público, búsqueda, historial de pedidos, tienda vigente y listado completo de usuarios ya habían evolucionado más allá de sus SP originales (`bdcatalogo.sql` incluso redefinía `sp_buscar_productos`), por lo que permanecen como SQL parametrizado ejecutado vía `BaseRepository` (`fetchAll`/`fetchOne`), evitando divergencias de esquema y manteniendo la lógica transaccional y de dominio en PHP (`OrderService` + `TransactionManager`).
