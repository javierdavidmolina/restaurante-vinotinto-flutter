USE vinotinto_db;

-- Roles MySQL alineados a los perfiles de la aplicación (MySQL 8.0+).
CREATE ROLE IF NOT EXISTS 'vinotinto_admin';
CREATE ROLE IF NOT EXISTS 'vinotinto_mesero';
CREATE ROLE IF NOT EXISTS 'vinotinto_chef';

GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Producto TO 'vinotinto_admin';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Pedido TO 'vinotinto_admin';
GRANT SELECT, INSERT, UPDATE, DELETE ON vinotinto_db.Detalle_Pedido TO 'vinotinto_admin';
GRANT SELECT ON vinotinto_db.Mesa TO 'vinotinto_admin';
GRANT SELECT, INSERT, UPDATE, DELETE ON vinotinto_db.Reserva TO 'vinotinto_admin';
GRANT SELECT ON vinotinto_db.Rol TO 'vinotinto_admin';
GRANT SELECT ON vinotinto_db.Usuario TO 'vinotinto_admin';
GRANT SELECT, INSERT ON vinotinto_db.Pago TO 'vinotinto_admin';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Secuencia TO 'vinotinto_admin';
GRANT EXECUTE ON PROCEDURE vinotinto_db.CrearReserva TO 'vinotinto_admin';
GRANT EXECUTE ON PROCEDURE vinotinto_db.ActualizarEstadoPedido TO 'vinotinto_admin';

GRANT SELECT ON vinotinto_db.Producto TO 'vinotinto_mesero';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Pedido TO 'vinotinto_mesero';
GRANT SELECT, INSERT, UPDATE, DELETE ON vinotinto_db.Detalle_Pedido TO 'vinotinto_mesero';
GRANT SELECT ON vinotinto_db.Mesa TO 'vinotinto_mesero';
GRANT SELECT, INSERT, UPDATE, DELETE ON vinotinto_db.Reserva TO 'vinotinto_mesero';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Novedad TO 'vinotinto_mesero';
GRANT SELECT, INSERT ON vinotinto_db.Pago TO 'vinotinto_mesero';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Secuencia TO 'vinotinto_mesero';
GRANT EXECUTE ON PROCEDURE vinotinto_db.CrearReserva TO 'vinotinto_mesero';
GRANT EXECUTE ON PROCEDURE vinotinto_db.ActualizarEstadoNovedad TO 'vinotinto_mesero';

GRANT SELECT ON vinotinto_db.Producto TO 'vinotinto_chef';
GRANT SELECT, UPDATE ON vinotinto_db.Pedido TO 'vinotinto_chef';
GRANT SELECT ON vinotinto_db.Detalle_Pedido TO 'vinotinto_chef';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Novedad TO 'vinotinto_chef';
GRANT SELECT, INSERT, UPDATE ON vinotinto_db.Secuencia TO 'vinotinto_chef';
GRANT EXECUTE ON PROCEDURE vinotinto_db.ActualizarEstadoPedido TO 'vinotinto_chef';
GRANT EXECUTE ON PROCEDURE vinotinto_db.ActualizarEstadoNovedad TO 'vinotinto_chef';

-- Conceder el rol correspondiente a cada cuenta MySQL del servidor de aplicación
-- mediante GRANT vinotinto_mesero TO 'cuenta_app'@'localhost'.
