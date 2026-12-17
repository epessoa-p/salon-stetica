-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-17_datos_de_prueba.sql                              ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: calendario con detalle de la cita al pasar el mouse
--  y el día de hoy remarcado.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven los usuarios con permiso para ver citas (appointments.view).
--  - published_at = NOW(): cuenta como «no leída» para todos desde que se
--    ejecuta. El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-17-calendario-detalle', 'Calendario: el detalle de la cita con solo pasar el mouse',
       CONCAT('En Agenda › Calendario, pasa el mouse sobre una cita y verás su detalle sin abrirla:', CHAR(10),
              '- Cliente y su teléfono, servicio, profesional y horario.', CHAR(10),
              '- Estado, precio y si ya está cobrada o falta cobrar.', CHAR(10),
              '- La nota de la cita, si tiene.', CHAR(10), CHAR(10),
              'Además, el día de hoy ahora aparece remarcado con un borde para ubicarlo de un vistazo.'),
       'mejora', 'appointments.view', '/admin/appointments/calendar', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-17-calendario-detalle');

-- Fin del script.
