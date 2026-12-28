-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-24_gift_card_enlace.sql                             ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: la gift card enviada por WhatsApp se ve con vista previa.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver gift cards (gift-cards.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-24-gift-card-enlace', 'La gift card se ve en el chat de WhatsApp',
       CONCAT('Al enviar una gift card con «Enviar por WhatsApp», el mensaje ahora lleva un enlace a la tarjeta.', CHAR(10), CHAR(10),
              '- En el chat se ve la tarjeta como vista previa: monto, Para y De, código y QR.', CHAR(10),
              '- Al abrir el enlace, quien la recibe ve su saldo disponible, el código y hasta cuándo vale.', CHAR(10),
              '- Si la gift card se agota, vence o se anula, el enlace deja de mostrarla.', CHAR(10),
              '- También va en el texto de «Compartir imagen», en la web y en la app.', CHAR(10), CHAR(10),
              'Recuerda: quien tenga el enlace puede usar la gift card, igual que con el código.'),
       'mejora', 'gift-cards.view', '/admin/gift-cards', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-24-gift-card-enlace');

-- Fin del script.
