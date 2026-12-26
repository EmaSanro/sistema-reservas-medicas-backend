-- Indices para las consultas mas usadas. No cambia ni borra datos.
--
--   docker compose exec -T db mysql -uroot -proot sistemareservas < init-db/migrations/2026-12-26_performance.sql
--
-- Se ejecuta una sola vez. Los dos indices que se reemplazan quedan cubiertos
-- por los nuevos, que empiezan por la misma columna (las FK los siguen usando).

ALTER TABLE reservas
    ADD INDEX idx_reservas_profesional_fecha (idprofesional, fecha_reserva),
    ADD INDEX idx_reservas_paciente_fecha (idpaciente, fecha_reserva),
    ADD INDEX idx_reservas_estado_fecha (estado, fecha_reserva),
    ADD INDEX idx_reservas_fecha (fecha_reserva),
    DROP INDEX reservas_ak_idprofesional,
    DROP INDEX reservas_ak_idpaciente;

ALTER TABLE access_attempt ADD INDEX idx_access_attempt_fecha (created_at);
