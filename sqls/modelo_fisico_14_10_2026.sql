CREATE DATABASE IF NOT EXISTS vinotinto_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE vinotinto_db;

CREATE TABLE IF NOT EXISTS Rol (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS Usuario (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(40) NOT NULL UNIQUE,
    id_rol INT NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_rol) REFERENCES Rol(id_rol)
);

CREATE TABLE IF NOT EXISTS Mesa (
    numero TINYINT UNSIGNED PRIMARY KEY,
    capacidad TINYINT UNSIGNED NOT NULL,
    CONSTRAINT chk_mesa_numero CHECK (numero BETWEEN 1 AND 10),
    CONSTRAINT chk_mesa_capacidad CHECK (capacidad BETWEEN 1 AND 12)
);

CREATE TABLE IF NOT EXISTS Producto (
    id_producto VARCHAR(100) PRIMARY KEY,
    categoria VARCHAR(40) NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(240) NOT NULL,
    precio DECIMAL(12, 0) UNSIGNED NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_producto_categoria CHECK (
        categoria IN ('Entradas', 'Platos fuertes', 'Bebidas', 'Postres')
    )
);

CREATE TABLE IF NOT EXISTS Pedido (
    id_pedido VARCHAR(100) PRIMARY KEY,
    numero BIGINT UNSIGNED NOT NULL UNIQUE,
    mesa TINYINT UNSIGNED NOT NULL,
    usuario VARCHAR(40) NOT NULL,
    estado ENUM('En cocina', 'Listo') NOT NULL DEFAULT 'En cocina',
    hora_entrada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    hora_finalizacion DATETIME NULL,
    actualizado_en DATETIME NULL,
    total DECIMAL(12, 0) UNSIGNED NOT NULL DEFAULT 0,
    estado_cuenta VARCHAR(255) NOT NULL DEFAULT 'abierta',
    descuento DOUBLE(8, 2) NOT NULL DEFAULT 0,
    fecha_cierre VARCHAR(255) NULL,
    FOREIGN KEY (mesa) REFERENCES Mesa(numero),
    FOREIGN KEY (usuario) REFERENCES Usuario(usuario),
    INDEX idx_pedido_estado_hora (estado, hora_entrada),
    INDEX idx_pedido_usuario_hora (usuario, hora_entrada)
);

CREATE TABLE IF NOT EXISTS Detalle_Pedido (
    id_detalle_pedido BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pedido VARCHAR(100) NOT NULL,
    plato_id VARCHAR(100) NULL,
    nombre_plato VARCHAR(80) NOT NULL,
    categoria VARCHAR(40) NOT NULL,
    cantidad INT UNSIGNED NOT NULL,
    precio_unitario DECIMAL(12, 0) UNSIGNED NOT NULL,
    subtotal DECIMAL(22, 0) UNSIGNED
        GENERATED ALWAYS AS (cantidad * precio_unitario) STORED,
    FOREIGN KEY (id_pedido) REFERENCES Pedido(id_pedido) ON DELETE CASCADE,
    FOREIGN KEY (plato_id) REFERENCES Producto(id_producto) ON DELETE SET NULL,
    CONSTRAINT chk_detalle_cantidad CHECK (cantidad > 0),
    INDEX idx_detalle_pedido (id_pedido)
);

CREATE TABLE IF NOT EXISTS Reserva (
    id_reserva VARCHAR(100) PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    personas TINYINT UNSIGNED NOT NULL,
    mesa TINYINT UNSIGNED NOT NULL,
    duracion_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    estado ENUM('Confirmada', 'Cancelada') NOT NULL DEFAULT 'Confirmada',
    fecha_hora_activa DATETIME
        GENERATED ALWAYS AS (
            IF(estado = 'Confirmada', TIMESTAMP(fecha, hora), NULL)
        ) STORED,
    usuario VARCHAR(40) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en DATETIME NULL,
    cancelada_en DATETIME NULL,
    FOREIGN KEY (mesa) REFERENCES Mesa(numero),
    FOREIGN KEY (usuario) REFERENCES Usuario(usuario),
    UNIQUE KEY uq_reserva_mesa_horario (mesa, fecha_hora_activa),
    INDEX idx_reserva_fecha_estado (fecha, estado),
    CONSTRAINT chk_reserva_personas CHECK (personas BETWEEN 1 AND 12),
    CONSTRAINT chk_reserva_duracion CHECK (duracion_minutos = 120),
    CONSTRAINT chk_reserva_hora CHECK (
        hora IN ('12:00:00', '14:00:00', '16:00:00', '18:00:00', '20:00:00')
    )
);

CREATE TABLE IF NOT EXISTS Novedad (
    ticket VARCHAR(20) PRIMARY KEY,
    tipo ENUM('Interna', 'De cliente') NOT NULL,
    motivo VARCHAR(120) NOT NULL,
    descripcion VARCHAR(1000) NULL,
    prioridad ENUM('Alta', 'Media', 'Baja') NOT NULL,
    estado ENUM('Abierta', 'En gestión', 'Resuelta') NOT NULL DEFAULT 'Abierta',
    usuario VARCHAR(40) NOT NULL,
    rol_registro ENUM('Mesero', 'Chef') NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en DATETIME NULL,
    estado_actualizado_en DATETIME NULL,
    FOREIGN KEY (usuario) REFERENCES Usuario(usuario),
    INDEX idx_novedad_estado_fecha (estado, fecha_hora),
    INDEX idx_novedad_tipo_estado (tipo, estado),
    CONSTRAINT chk_novedad_motivo CHECK (
        (tipo = 'Interna' AND motivo IN (
            'Falla en el sistema o en la tablet',
            'Producto agotado',
            'Falla de un equipo de cocina (estufa, nevera, freidora)',
            'Retraso en la cocina',
            'Problema con el datáfono o la caja',
            'Mesa o reserva mal asignada',
            'Otro'
        ))
        OR
        (tipo = 'De cliente' AND motivo IN (
            'Demora en la atención',
            'Error en el pedido',
            'La cuenta no coincide con lo consumido',
            'Problema con el pago',
            'Mala atención del personal',
            'Problema con una reserva',
            'Otro'
        ))
    )
);

CREATE TABLE IF NOT EXISTS Pago (
    id_pago BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pedido VARCHAR(100) NOT NULL,
    metodo_pago VARCHAR(255) NOT NULL,
    monto DOUBLE(8, 2) NOT NULL,
    es_abono BOOLEAN NOT NULL DEFAULT FALSE,
    fecha_pago VARCHAR(255) NOT NULL,
    usuario VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES Pedido(id_pedido)
);

CREATE TABLE IF NOT EXISTS Secuencia (
    nombre VARCHAR(20) PRIMARY KEY,
    valor BIGINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT IGNORE INTO Secuencia (nombre, valor)
VALUES ('pedido', 0), ('ticket', 0);
