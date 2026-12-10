ALTER TABLE detalle_pedido ADD COLUMN precio_unitario DECIMAL(12,2) NULL AFTER cantidad;

UPDATE detalle_pedido d
JOIN pedido pe ON pe.id_pedido = d.id_pedido
JOIN producto p ON p.id_producto = d.id_producto
SET d.precio_unitario = p.precio
WHERE d.precio_unitario IS NULL AND pe.estado <> 'CARRITO';
