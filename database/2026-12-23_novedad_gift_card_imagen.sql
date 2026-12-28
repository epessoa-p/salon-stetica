-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_novedad_pago_dividido.sql                        ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: compartir la gift card como imagen.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver gift cards (gift-cards.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-23-gift-card-imagen', 'Comparte la gift card como imagen',
       CONCAT('En el detalle de una gift card ahora está el botón «Compartir imagen».', CHAR(10), CHAR(10),
              'Arma la tarjeta como foto, con tu logo, el monto, Para y De, el mensaje, el código y el QR.', CHAR(10),
              '- En el celular se abre el menú de compartir: elige WhatsApp u otra app y a quién mandarla.', CHAR(10),
              '- En la computadora se descarga la imagen para adjuntarla en WhatsApp Web.', CHAR(10),
              '- En la app (nueva versión), en Menú › Gift cards, consulta el código y toca «Compartir imagen».', CHAR(10), CHAR(10),
              'Recuerda: quien tenga la imagen puede usar la gift card, igual que con el código.'),
       'mejora', 'gift-cards.view', '/admin/gift-cards', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-23-gift-card-imagen');

-- Fin del script.
