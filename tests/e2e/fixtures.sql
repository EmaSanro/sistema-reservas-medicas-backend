-- Datos minimos para la suite end-to-end (tests/e2e/run.sh).
-- __HASH__ se reemplaza por el bcrypt de la password de prueba al cargarlo.
USE sistemareservas;
SET NAMES utf8mb4;

INSERT INTO usuario (id, nombre, apellido, rol, email, telefono, password, activo, motivo_baja, fecha_baja) VALUES
(1, 'Lucía',   'Fernández', 'Paciente',    'paciente1@test.local', '2914500001', '__HASH__', TRUE,  NULL, NULL),
(2, 'Martín',  'González',  'Paciente',    'paciente2@test.local', '2914500002', '__HASH__', TRUE,  NULL, NULL),
(3, 'Ignacio', 'López',     'Paciente',    'inactivo@test.local',  '2914500003', '__HASH__', FALSE, 'Solicitud del paciente', NOW()),
(6, 'Carlos',  'Méndez',    'Profesional', 'prof1@test.local',     '2914500006', '__HASH__', TRUE,  NULL, NULL),
(7, 'Ana',     'Suárez',    'Profesional', 'prof2@test.local',     '2914500007', '__HASH__', TRUE,  NULL, NULL),
(8, 'Roberto', 'Herrera',   'Profesional', 'profbaja@test.local',  '2914500008', '__HASH__', FALSE, 'Se mudó', NOW()),
(9, 'Elena',   'Castillo',  'Admin',       'admin@test.local',     '2914500009', '__HASH__', TRUE,  NULL, NULL);

INSERT INTO profesional (idprofesional, profesion) VALUES (6, 'Médico Clínico'), (7, 'Psicóloga'), (8, 'Traumatólogo');

INSERT INTO consultorio (id, direccion, ciudad, horario_apertura, horario_cierre, idprofesional) VALUES
(1, 'Av. San Martín 1250, Piso 2', 'Tres Arroyos', '08:00:00', '16:00:00', 6),
(2, 'Calle Moreno 780',            'Tres Arroyos', '09:00:00', '17:00:00', 7),
(3, 'Calle Belgrano 95',           'Tres Arroyos', '10:00:00', '18:00:00', NULL);

INSERT INTO reservas (id, idprofesional, idpaciente, fecha_reserva, estado) VALUES
(1, 6, 1, TIMESTAMP(CURDATE() + INTERVAL 3 DAY,  '10:00:00'), 'Confirmada'),
(2, 7, 2, TIMESTAMP(CURDATE() + INTERVAL 6 DAY,  '11:30:00'), 'Confirmada'),
(3, 6, 2, TIMESTAMP(CURDATE() - INTERVAL 10 DAY, '09:00:00'), 'Completada'),
-- Unico vinculo entre prof2 y paciente1, y esta cancelado: no le da acceso a sus datos.
(4, 7, 1, TIMESTAMP(CURDATE() + INTERVAL 20 DAY, '10:00:00'), 'Cancelada');
