USE vinotinto_db;

DELIMITER //
CREATE TRIGGER AntesActualizarPedido
BEFORE UPDATE ON Pedido
FOR EACH ROW
BEGIN
    IF OLD.estado = 'Listo' AND NEW.estado <> OLD.estado THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un pedido Listo no puede volver a cocina.';
    END IF;

    IF OLD.estado = 'En cocina' AND NEW.estado = 'Listo'
       AND NEW.hora_finalizacion IS NULL THEN
        SET NEW.hora_finalizacion = CURRENT_TIMESTAMP;
    END IF;

    IF NOT (OLD.mesa <=> NEW.mesa) OR NOT (OLD.total <=> NEW.total) THEN
        SET NEW.actualizado_en = CURRENT_TIMESTAMP;
    END IF;
END //

CREATE TRIGGER DespuesInsertarDetallePedido
AFTER INSERT ON Detalle_Pedido
FOR EACH ROW
BEGIN
    UPDATE Pedido
    SET total = (
        SELECT COALESCE(SUM(subtotal), 0)
        FROM Detalle_Pedido
        WHERE id_pedido = NEW.id_pedido
    )
    WHERE id_pedido = NEW.id_pedido;
END //

CREATE TRIGGER DespuesActualizarDetallePedido
AFTER UPDATE ON Detalle_Pedido
FOR EACH ROW
BEGIN
    UPDATE Pedido
    SET total = (
        SELECT COALESCE(SUM(subtotal), 0)
        FROM Detalle_Pedido
        WHERE id_pedido = NEW.id_pedido
    )
    WHERE id_pedido = NEW.id_pedido;

    IF OLD.id_pedido <> NEW.id_pedido THEN
        UPDATE Pedido
        SET total = (
            SELECT COALESCE(SUM(subtotal), 0)
            FROM Detalle_Pedido
            WHERE id_pedido = OLD.id_pedido
        )
        WHERE id_pedido = OLD.id_pedido;
    END IF;
END //

CREATE TRIGGER DespuesEliminarDetallePedido
AFTER DELETE ON Detalle_Pedido
FOR EACH ROW
BEGIN
    UPDATE Pedido
    SET total = (
        SELECT COALESCE(SUM(subtotal), 0)
        FROM Detalle_Pedido
        WHERE id_pedido = OLD.id_pedido
    )
    WHERE id_pedido = OLD.id_pedido;
END //
DELIMITER ;
