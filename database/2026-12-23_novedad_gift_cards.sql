-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_gift_cards.sql                                   ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: módulo de gift cards (tarjetas de regalo).
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver gift cards (gift-cards.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-23-gift-cards', 'Nuevo: gift cards (tarjetas de regalo)',
       CONCAT('Ahora puedes vender gift cards en Ventas › Gift cards:', CHAR(10),
              '- Elige un monto rápido o escribe otro, con Para, De y un mensaje.', CHAR(10),
              '- Cada una tiene su código (GC-XXXX-XXXX) y su vencimiento, o no vence.', CHAR(10),
              '- Imprímela con QR o envíala por WhatsApp a quien la recibe.', CHAR(10), CHAR(10),
              'Para cobrar con ella, en el Punto de Venta toca «+ Pagar con gift card» y escribe el código. El saldo que quede se usa en otras visitas.', CHAR(10),
              'La vigencia y los montos rápidos se configuran en Configuración › Preferencias.'),
       'nuevo', 'gift-cards.view', '/admin/gift-cards', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-23-gift-cards');

-- Fin del script.
