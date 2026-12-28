-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-22_novedad_menu_secciones.sql                       ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: al agendar una cita, la sucursal se completa con
--  la del especialista elegido.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden agendar citas (appointments.create).
--  - El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-22-cita-sucursal', 'La cita toma la sucursal del especialista',
       CONCAT('Al agendar una cita, cuando eliges al especialista la sucursal se completa sola con la suya.', CHAR(10),
              'Si necesitas otra, puedes cambiarla antes de guardar.'),
       'mejora', 'appointments.create', '/admin/appointments', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-22-cita-sucursal');

-- Fin del script.
