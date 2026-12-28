-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-24_novedad_gift_card_lotes.sql                      ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: activar gift cards impresas desde la app.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden vender gift cards (gift-cards.create).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-24-gift-card-activar-app', 'Activa gift cards impresas desde la app',
       CONCAT('En la app (nueva versión), en Menú › Gift cards, escribe el código de una tarjeta impresa «Sin activar» y toca «Activar tarjeta».', CHAR(10), CHAR(10),
              '- Venta: elige la forma de pago y la caja o cuenta a donde entra el dinero.', CHAR(10),
              '- Cortesía: indica el motivo; no entra dinero.', CHAR(10),
              '- Si quieres, carga Para, De y el teléfono para enviarla por WhatsApp.', CHAR(10), CHAR(10),
              'Al activarla ya se puede usar para pagar y compartir como imagen.'),
       'mejora', 'gift-cards.create', '/admin/gift-cards', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-24-gift-card-activar-app');

-- Fin del script.
