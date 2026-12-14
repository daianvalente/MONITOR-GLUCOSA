CREATE DATABASE IF NOT EXISTS monitor_glucosa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE monitor_glucosa;

-- Tabla de usuarios (pacientes y cuidadores)
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('paciente', 'cuidador') NOT NULL DEFAULT 'paciente',
    rango_min INT NOT NULL DEFAULT 80,
    rango_max INT NOT NULL DEFAULT 180,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabla momentos de medición 
CREATE TABLE momentos_medicion (
    id_momento INT AUTO_INCREMENT PRIMARY KEY,
    descripcion VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

-- Tabla central de mediciones (apto para soft delete)
CREATE TABLE mediciones (
    id_medicion INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_momento INT NOT NULL,
    valor_glucosa INT NOT NULL,
    tendencia ENUM('subiendo_rapido', 'subiendo', 'estable', 'bajando', 'bajando_rapido') NOT NULL DEFAULT 'estable',
    insulina_unidades DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    carbohidratos_gr INT NOT NULL DEFAULT 0,
    observaciones VARCHAR(255) NULL,
    fecha_hora DATETIME NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_baja DATETIME NULL,
    motivo_baja VARCHAR(150) NULL,
    CONSTRAINT fk_mediciones_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_mediciones_momento FOREIGN KEY (id_momento) REFERENCES momentos_medicion(id_momento)
) ENGINE=InnoDB;

-- Tabla de auditoría y trazabilidad
CREATE TABLE auditoria_mediciones (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    id_medicion INT NOT NULL,
    id_usuario_accion INT NOT NULL,
    accion ENUM('ALTA', 'MODIFICACION', 'BAJA_LOGICA') NOT NULL,
    valor_anterior INT NULL,
    valor_nuevo INT NULL,
    detalle VARCHAR(255) NULL,
    fecha_accion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_auditoria_medicion FOREIGN KEY (id_medicion) REFERENCES mediciones(id_medicion),
    CONSTRAINT fk_auditoria_usuario FOREIGN KEY (id_usuario_accion) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB;

-- Datos iniciales

INSERT INTO momentos_medicion (descripcion) VALUES
('Ayunas'),
('Pre-almuerzo'),
('Post-almuerzo'),
('Pre-cena'),
('Post-cena'),
('Madrugada'),
('Antes de ejercicio'),
('Después de ejercicio')   ;

-- Usuario de prueba 
INSERT INTO usuarios (nombre, email, password_hash, rol, rango_min, rango_max) VALUES
('Paciente Demo', 'paciente@ejemplo.com', '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe.u9d7M8.9pQ2X4vL6nB8cR1tY3uI5oK', 'paciente', 80, 180);

-- Mediciones iniciales para probar el monitor en tiempo real y sus reportes
INSERT INTO mediciones (id_usuario, id_momento, valor_glucosa, tendencia, insulina_unidades, carbohidratos_gr, observaciones, fecha_hora) VALUES
(1, 1, 98, 'estable', 0.0, 0, 'Control al despertar', '2026-12-04 07:30:00'),
(1, 2, 112, 'subiendo', 4.5, 45, 'Antes de comer pastas', '2026-12-04 12:30:00'),
(1, 3, 156, 'bajando', 0.0, 0, 'Pico leve post comida', '2026-12-04 14:30:00');

INSERT INTO auditoria_mediciones (id_medicion, id_usuario_accion, accion, valor_anterior, valor_nuevo, detalle) VALUES
(1, 1, 'ALTA', NULL, 98, 'Carga inicial de medición en ayunas'),
(2, 1, 'ALTA', NULL, 112, 'Carga inicial pre-almuerzo'),
(3, 1, 'ALTA', NULL, 156, 'Carga inicial post-almuerzo');