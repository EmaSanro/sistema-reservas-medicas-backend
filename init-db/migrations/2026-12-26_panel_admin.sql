-- Panel de administracion: cambios sobre una base existente. Solo agrega.
--
--   docker compose exec -T db mysql -uroot -proot --default-character-set=utf8mb4 sistemareservas < init-db/migrations/2026-12-26_panel_admin.sql
--
-- Se ejecuta una sola vez. Las cuentas existentes quedan con created_at NULL
-- ("sin dato"): no se inventa una fecha de alta.
-- (En esta carpeta docker-entrypoint-initdb.d no ejecuta nada por su cuenta.)

ALTER TABLE usuario
    ADD COLUMN created_at datetime NULL,
    ADD COLUMN debe_cambiar_password bool NOT NULL DEFAULT FALSE,
    ADD COLUMN password_actualizada_en datetime(6) NULL;

-- El default va aparte: agregado junto con la columna completaria las filas viejas.
ALTER TABLE usuario MODIFY COLUMN created_at datetime NULL DEFAULT CURRENT_TIMESTAMP;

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

-- Reference: fk_correo_usuario (table: correo_enviado)
ALTER TABLE correo_enviado ADD CONSTRAINT fk_correo_usuario FOREIGN KEY fk_correo_usuario (usuario_id)
    REFERENCES usuario (id);

ALTER TABLE correo_enviado ADD CONSTRAINT fk_correo_admin FOREIGN KEY fk_correo_admin (enviado_por)
    REFERENCES usuario (id);

ALTER TABLE configuracion ADD CONSTRAINT fk_configuracion_usuario FOREIGN KEY fk_configuracion_usuario (actualizado_por)
    REFERENCES usuario (id);
