USE vinotinto_db;

DELIMITER //
CREATE PROCEDURE CrearReserva(
    IN p_id_reserva VARCHAR(100),
    IN p_nombre VARCHAR(80),
    IN p_fecha DATE,
    IN p_hora TIME,
    IN p_personas TINYINT UNSIGNED,
    IN p_mesa TINYINT UNSIGNED,
    IN p_usuario VARCHAR(40)
)
BEGIN
    DECLARE v_capacidad TINYINT UNSIGNED DEFAULT NULL;

    SELECT capacidad INTO v_capacidad
    FROM Mesa
    WHERE numero = p_mesa;

    IF v_capacidad IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La mesa indicada no existe.';
    END IF;

    IF p_personas < 1 OR p_personas > v_capacidad THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La cantidad de personas supera la capacidad de la mesa.';
    END IF;

    IF p_hora NOT IN ('12:00:00', '14:00:00', '16:00:00', '18:00:00', '20:00:00') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La hora no corresponde a una franja de reserva.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM Reserva
        WHERE mesa = p_mesa
          AND fecha = p_fecha
          AND hora = p_hora
          AND estado = 'Confirmada'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La mesa ya está reservada en ese horario.';
    END IF;

    INSERT INTO Reserva (
        id_reserva, nombre, fecha, hora, personas, mesa, duracion_minutos, estado, usuario
    )
    VALUES (
        p_id_reserva, p_nombre, p_fecha, p_hora, p_personas, p_mesa, 120, 'Confirmada', p_usuario
    );
END //

CREATE PROCEDURE ActualizarEstadoPedido(
    IN p_id_pedido VARCHAR(100),
    IN p_nuevo_estado VARCHAR(20)
)
BEGIN
    IF p_nuevo_estado <> 'Listo' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El único cambio de estado permitido es En cocina a Listo.';
    END IF;

    UPDATE Pedido
    SET estado = 'Listo',
        hora_finalizacion = CURRENT_TIMESTAMP
    WHERE id_pedido = p_id_pedido
      AND estado = 'En cocina';

    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El pedido no existe o ya no está En cocina.';
    END IF;
END //

CREATE PROCEDURE ActualizarEstadoNovedad(
    IN p_ticket VARCHAR(20),
    IN p_nuevo_estado VARCHAR(20)
)
BEGIN
    IF p_nuevo_estado NOT IN ('Abierta', 'En gestión', 'Resuelta') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El estado de la novedad no es válido.';
    END IF;

    IF NOT EXISTS (SELECT 1 FROM Novedad WHERE ticket = p_ticket) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se encontró el ticket indicado.';
    END IF;

    UPDATE Novedad
    SET estado = p_nuevo_estado,
        estado_actualizado_en = CURRENT_TIMESTAMP,
        actualizada_en = CURRENT_TIMESTAMP
    WHERE ticket = p_ticket;
END //
DELIMITER ;
