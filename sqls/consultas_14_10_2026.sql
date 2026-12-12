USE vinotinto_db;

-- Menú activo, agrupado por las categorías que muestra la página Pedidos.
SELECT id_producto, categoria, nombre, descripcion, precio
FROM Producto
WHERE activo = TRUE
ORDER BY FIELD(categoria, 'Entradas', 'Platos fuertes', 'Bebidas', 'Postres'), nombre;

-- Historial de pedidos de un usuario, como en la actividad de la sesión.
SELECT p.id_pedido, p.numero, p.mesa, p.estado, p.hora_entrada, p.total,
       dp.plato_id, dp.nombre_plato, dp.categoria, dp.cantidad, dp.precio_unitario, dp.subtotal
FROM Pedido AS p
JOIN Detalle_Pedido AS dp ON dp.id_pedido = p.id_pedido
WHERE p.usuario = 'mesero'
ORDER BY p.hora_entrada DESC, p.numero DESC;

-- Comandas pendientes para la pantalla Cocina.
SELECT p.id_pedido, p.numero, p.mesa, p.hora_entrada, p.total,
       dp.nombre_plato, dp.cantidad
FROM Pedido AS p
JOIN Detalle_Pedido AS dp ON dp.id_pedido = p.id_pedido
WHERE p.estado = 'En cocina'
ORDER BY p.hora_entrada, p.numero;

-- Pedidos listos que se muestran en las notificaciones del dashboard.
SELECT id_pedido, numero, mesa, usuario, hora_finalizacion
FROM Pedido
WHERE estado = 'Listo'
ORDER BY hora_finalizacion DESC;

-- Reservas confirmadas de una fecha (reemplazar la fecha al consultar).
SELECT r.id_reserva, r.nombre, r.fecha, r.hora, r.personas, r.mesa,
       m.capacidad, r.estado, r.usuario
FROM Reserva AS r
JOIN Mesa AS m ON m.numero = r.mesa
WHERE r.fecha = CURRENT_DATE
  AND r.estado = 'Confirmada'
ORDER BY r.hora, r.mesa;

-- Tickets que aparecen en el tablero de Novedades.
SET @tipo = NULL;
SET @estado = NULL;
SELECT ticket, tipo, motivo, descripcion, prioridad, estado, usuario, rol_registro,
       fecha_hora, actualizada_en
FROM Novedad
WHERE (@tipo IS NULL OR tipo = @tipo)
  AND (@estado IS NULL OR estado = @estado)
ORDER BY fecha_hora DESC;

-- Cuentas abiertas con resumen de pagos, como en la pantalla Pagos.
SELECT p.id_pedido, p.numero, p.mesa, p.usuario, p.total, p.descuento,
       COALESCE(SUM(pg.monto), 0) AS pagado,
       GREATEST(
           0,
           ROUND(p.total * (1 - p.descuento / 100), 0) - COALESCE(SUM(pg.monto), 0)
       ) AS saldo
FROM Pedido AS p
LEFT JOIN Pago AS pg ON pg.id_pedido = p.id_pedido
WHERE p.estado_cuenta = 'abierta'
GROUP BY p.id_pedido, p.numero, p.mesa, p.usuario, p.total, p.descuento
ORDER BY p.mesa, p.hora_entrada DESC;

-- Historial de pagos por pedido.
SELECT id_pago, id_pedido, metodo_pago, monto, es_abono, fecha_pago, usuario
FROM Pago
ORDER BY fecha_pago DESC, id_pago DESC;

-- Indicadores del dashboard.
SELECT
    (SELECT COUNT(*) FROM Pedido WHERE estado = 'En cocina') AS pedidos_activos,
    (SELECT COUNT(*) FROM Reserva
     WHERE fecha = CURRENT_DATE AND estado = 'Confirmada') AS reservas_de_hoy,
    (SELECT COUNT(*) FROM Novedad
     WHERE estado IN ('Abierta', 'En gestión')) AS novedades_abiertas;
