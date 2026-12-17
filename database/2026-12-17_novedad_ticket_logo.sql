-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-17_novedad_calendario_detalle.sql                   ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: el ticket de venta lleva el logo de la empresa.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven los usuarios que cobran (sales.create).
--  - published_at = NOW(): cuenta como «no leída» para todos desde que se
--    ejecuta. El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-17-ticket-logo', 'Tu logo en el ticket de venta',
       CONCAT('Al imprimir el ticket de una venta, ahora aparece arriba el logo de tu empresa.', CHAR(10),
              '- Se toma el logo cargado en Mi empresa.', CHAR(10),
              '- Si aún no tienes logo, el ticket sale como siempre, con el nombre del salón.'),
       'mejora', 'sales.create', NULL, NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-17-ticket-logo');

-- Fin del script.
