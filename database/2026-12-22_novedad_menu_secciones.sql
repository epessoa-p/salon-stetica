-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-17_novedad_ticket_logo.sql                          ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: nuevo diseño del menú lateral (secciones con ícono
--  de color, contador y un punto en la sección donde estás).
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven todos los usuarios de las empresas activas (sin permiso).
--  - published_at = NOW(): cuenta como «no leída» para todos desde que se
--    ejecuta. El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-22-menu-secciones', 'Nuevo diseño del menú',
       CONCAT('Renovamos el menú de la izquierda para que encuentres todo más rápido:', CHAR(10),
              '- Cada sección tiene su ícono de color y muestra cuántas pantallas tiene.', CHAR(10),
              '- La sección abierta se ve como una tarjeta, con sus pantallas debajo.', CHAR(10),
              '- Un punto verde en el ícono te indica en qué sección estás.', CHAR(10), CHAR(10),
              'Dashboard, Mi asistencia y el Manual ahora están en la sección «Principal».'),
       'mejora', NULL, NULL, NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-22-menu-secciones');

-- Fin del script.
