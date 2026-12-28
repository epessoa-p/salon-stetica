-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE: (ninguno; no depende de otro script)     ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: las cotizaciones suman las promociones en «Descuentos».
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver cotizaciones (quotes.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.
--  - Las cotizaciones guardadas antes de esta corrección conservan su
--      «Descuentos» anterior; su total siempre fue correcto.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-26-cotizacion-descuentos', 'Cotizaciones: los descuentos ahora incluyen las promociones',
       CONCAT('Corregimos el resumen de las cotizaciones.', CHAR(10), CHAR(10),
              '- Cuando una promoción se aplicaba a una línea, la cotización la descontaba del total pero no la mostraba en «Descuentos», y el resumen no cuadraba.', CHAR(10),
              '- Desde ahora, «Descuentos» suma también las promociones, igual que en la venta.', CHAR(10),
              '- Las cotizaciones guardadas antes mantienen su total correcto; solo su línea de «Descuentos» queda como estaba.'),
       'correccion', 'quotes.view', '/admin/quotes', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-26-cotizacion-descuentos');

-- Fin del script.
