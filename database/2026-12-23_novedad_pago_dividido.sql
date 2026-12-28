-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_pago_dividido.sql                                ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: pago dividido en el Punto de Venta.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden cambiar las preferencias (settings.edit), que
--      son quienes pueden encenderlo.
--  - El NOT EXISTS por `code` evita duplicarla si se repite.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-23-pago-dividido', 'Cobra una venta con varias formas de pago',
       CONCAT('Ahora puedes repartir un cobro entre varias formas de pago, por ejemplo una parte en efectivo y el resto con tarjeta.', CHAR(10), CHAR(10),
              'Para usarlo, enciende «Permitir dividir el pago» en Configuración → Preferencias.', CHAR(10),
              'Después, en la ventana de cobro del Punto de Venta (web y app), pulsa «Dividir en varios pagos».', CHAR(10), CHAR(10),
              'Cada pago entra a la caja en su forma y el vuelto sale del pago en efectivo.'),
       'nuevo', 'settings.edit', '/admin/settings', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-23-pago-dividido');

-- Fin del script.
