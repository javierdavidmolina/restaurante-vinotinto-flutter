USE vinotinto_db;

DELIMITER //
CREATE FUNCTION CalcularSubtotal(
    p_precio DECIMAL(12, 0),
    p_cantidad INT UNSIGNED
)
RETURNS DECIMAL(22, 0)
DETERMINISTIC
NO SQL
BEGIN
    RETURN p_precio * p_cantidad;
END //
DELIMITER ;
