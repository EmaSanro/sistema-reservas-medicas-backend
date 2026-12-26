-- Created by Redgate Data Modeler (https://datamodeler.redgate-platform.com)
-- Last modification date: 2026-02-09 21:20:22.429
DROP DATABASE IF EXISTS sistemareservas;

CREATE DATABASE sistemareservas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistemareservas;

-- tables
-- Table: Consultorio
CREATE TABLE consultorio (
    id int  NOT NULL AUTO_INCREMENT,
    direccion varchar(100)  NOT NULL,
    ciudad varchar(60)  NOT NULL,
    horario_apertura time  NOT NULL,
    horario_cierre time  NOT NULL,
    idprofesional int  NULL,
    UNIQUE INDEX ak_idprofesional (idprofesional),
    CONSTRAINT pk_id PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: Nota
CREATE TABLE nota (
    id int  NOT NULL AUTO_INCREMENT,
    motivo_visita varchar(150)  NOT NULL,
    texto_nota text  NOT NULL,
    reserva_id int  NOT NULL,
    created_at date NOT NULL DEFAULT (CURRENT_DATE),
    CONSTRAINT pk_nota PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: Profesional
CREATE TABLE profesional (
    idprofesional int  NOT NULL,
    profesion varchar(60)  NOT NULL,
    CONSTRAINT pk_profesional PRIMARY KEY (idprofesional)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: Reservas
CREATE TABLE reservas (
    id int  NOT NULL AUTO_INCREMENT,
    idprofesional int  NOT NULL,
    idpaciente int  NOT NULL,
    fecha_reserva datetime  NOT NULL,
    estado varchar(15)  NOT NULL,
    fecha_cancelacion datetime  NULL,
    notificado bool NOT NULL DEFAULT 0,
    INDEX idx_reservas_profesional_fecha (idprofesional, fecha_reserva),
    INDEX idx_reservas_paciente_fecha (idpaciente, fecha_reserva),
    INDEX idx_reservas_estado_fecha (estado, fecha_reserva),
    INDEX idx_reservas_fecha (fecha_reserva),
    CONSTRAINT pk_reservas PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: Usuario
CREATE TABLE usuario (
    id int  NOT NULL AUTO_INCREMENT,
    nombre varchar(50)  NOT NULL,
    apellido varchar(70)  NOT NULL,
    rol varchar(15)  NOT NULL,
    email varchar(150) NOT NULL,
    telefono varchar(45) NOT NULL,
    password varchar(150)  NOT NULL,
    activo bool  NOT NULL DEFAULT TRUE,
    motivo_baja varchar(255)  NULL,
    fecha_baja datetime  NULL,
    created_at datetime  NULL DEFAULT CURRENT_TIMESTAMP,   -- NULL: cuentas anteriores a esta columna
    debe_cambiar_password bool  NOT NULL DEFAULT FALSE,     -- contraseña temporal entregada por un admin
    password_actualizada_en datetime(6)  NULL,              -- invalida los tokens emitidos con la anterior
    INDEX usuario_ak_rol(rol),
    UNIQUE INDEX email_ak (email),
    UNIQUE INDEX telefono_ak (telefono),
    CONSTRAINT pk_usuario PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: archivo_nota
CREATE TABLE archivo_nota (
    id int  NOT NULL AUTO_INCREMENT,
    nombre_original varchar(255)  NOT NULL,
    nombre_sistema varchar(255)  NOT NULL,
    ruta varchar(500)  NOT NULL,
    tipo_archivo varchar(50)  NOT NULL,
    peso int  NOT NULL,
    fecha_subida datetime  NOT NULL,
    nota_id int  NOT NULL,
    CONSTRAINT pk_archivo_nota PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: access_attempt
-- Contadores del rate limiting. Infraestructura pura: no mapea a ninguna
-- entidad de dominio, por eso va nombrada en ingles.
-- Una fila por intento y por clave: un login fallido escribe dos
-- (identifier + ip), un intento de registro escribe una (solo ip).
CREATE TABLE access_attempt (
    id int  NOT NULL AUTO_INCREMENT,
    action varchar(20)  NOT NULL,      -- 'login' | 'registration'
    key_type varchar(20)  NOT NULL,    -- 'identifier' | 'ip'
    key_value varchar(190)  NOT NULL,  -- identificador normalizado o IP
    created_at datetime  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_access_attempt_count (action, key_type, key_value, created_at),
    INDEX idx_access_attempt_fecha (created_at),
    CONSTRAINT pk_access_attempt PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: auditoria
-- Registro de solo agregado: quien hizo que y cuando. El nombre y el rol del
-- actor se copian en el momento, asi el historial no cambia si cambia la cuenta.
CREATE TABLE auditoria (
    id bigint  NOT NULL AUTO_INCREMENT,
    operacion varchar(40)  NOT NULL,
    entidad varchar(30)  NOT NULL,
    entidad_id int  NULL,
    actor_id int  NULL,
    actor_nombre varchar(121)  NOT NULL,
    actor_rol varchar(15)  NULL,
    resultado varchar(10)  NOT NULL,     -- 'exito' | 'fallo'
    detalle json  NULL,                  -- detalle.usuarios: ids de las cuentas involucradas
    ip varchar(45)  NULL,
    created_at datetime  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auditoria_fecha (created_at),
    INDEX idx_auditoria_actor (actor_id, created_at),
    INDEX idx_auditoria_entidad (entidad, entidad_id),
    INDEX idx_auditoria_operacion (operacion, created_at),
    INDEX idx_auditoria_usuarios ((CAST(detalle->'$.usuarios' AS UNSIGNED ARRAY))),
    CONSTRAINT pk_auditoria PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

CREATE TRIGGER auditoria_sin_update BEFORE UPDATE ON auditoria
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoria no se puede modificar';
CREATE TRIGGER auditoria_sin_delete BEFORE DELETE ON auditoria
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoria no se puede borrar';

-- Table: correo_enviado
-- Correos que manda la administracion (manuales y avisos de baja).
CREATE TABLE correo_enviado (
    id int  NOT NULL AUTO_INCREMENT,
    usuario_id int  NOT NULL,
    destinatario varchar(150)  NOT NULL,
    tipo varchar(20)  NOT NULL,          -- 'manual' | 'baja' | 'turno_cancelado'
    asunto varchar(150)  NOT NULL,
    mensaje text  NOT NULL,
    estado varchar(10)  NOT NULL,        -- 'Pendiente' | 'Enviando' | 'Enviado' | 'Fallido'
    enviado_por int  NULL,
    created_at datetime  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reclamado_en datetime  NULL,
    enviado_en datetime  NULL,
    INDEX idx_correo_estado (estado, id),
    INDEX idx_correo_usuario (usuario_id, id),
    CONSTRAINT pk_correo_enviado PRIMARY KEY (id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- Table: configuracion
-- Ajustes editables desde el panel. Los secretos van cifrados (ver Cifrador).
CREATE TABLE configuracion (
    clave varchar(40)  NOT NULL,
    valor text  NOT NULL,
    cifrado bool  NOT NULL DEFAULT FALSE,
    actualizado_por int  NULL,
    actualizado_en datetime  NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_configuracion PRIMARY KEY (clave)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- foreign keys
-- Reference: Reservas_Usuario (table: Reservas)
ALTER TABLE reservas ADD CONSTRAINT reservas_usuario FOREIGN KEY reservas_usuario (idpaciente)
    REFERENCES usuario (id);

-- Reference: fk_consultorio_profesional (table: Consultorio)
ALTER TABLE consultorio ADD CONSTRAINT fk_consultorio_profesional FOREIGN KEY fk_consultorio_profesional (idprofesional)
    REFERENCES profesional (idprofesional)
    ON DELETE CASCADE
    ON UPDATE CASCADE;

-- Reference: fk_nota_archivo_nota (table: archivo_nota)
ALTER TABLE archivo_nota ADD CONSTRAINT fk_nota_archivo_nota FOREIGN KEY fk_nota_archivo_nota (nota_id)
    REFERENCES nota (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE;

-- Reference: fk_nota_reservas (table: Nota)
ALTER TABLE nota ADD CONSTRAINT fk_nota_reservas FOREIGN KEY fk_nota_reservas (reserva_id)
    REFERENCES reservas (id);

-- Reference: fk_profesional_usuario (table: Profesional)
ALTER TABLE profesional ADD CONSTRAINT fk_profesional_usuario FOREIGN KEY fk_profesional_usuario (idprofesional)
    REFERENCES usuario (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE;

-- Reference: fk_reservas_profesional (table: Reservas)
ALTER TABLE reservas ADD CONSTRAINT fk_reservas_profesional FOREIGN KEY fk_reservas_profesional (idprofesional)
    REFERENCES profesional (idprofesional);

-- Reference: fk_correo_usuario (table: correo_enviado)
ALTER TABLE correo_enviado ADD CONSTRAINT fk_correo_usuario FOREIGN KEY fk_correo_usuario (usuario_id)
    REFERENCES usuario (id);

ALTER TABLE correo_enviado ADD CONSTRAINT fk_correo_admin FOREIGN KEY fk_correo_admin (enviado_por)
    REFERENCES usuario (id);

ALTER TABLE configuracion ADD CONSTRAINT fk_configuracion_usuario FOREIGN KEY fk_configuracion_usuario (actualizado_por)
    REFERENCES usuario (id);

-- End of file.

