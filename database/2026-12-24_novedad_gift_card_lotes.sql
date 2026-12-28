-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-24_gift_card_lotes.sql                              ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: gift cards en lote para imprimir y de cortesía.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver gift cards (gift-cards.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-24-gift-card-lotes', 'Imprime gift cards en lote y regala cortesías',
       CONCAT('Ahora puedes tener gift cards impresas listas para vender.', CHAR(10), CHAR(10),
              '- En Gift cards › «Lotes para imprimir», crea un lote: cuántas, el monto y cuántos meses valen desde la venta.', CHAR(10),
              '- Se imprimen 10 por hoja A4, tamaño tarjeta de crédito, con su código, QR y renglones para escribir Para y De.', CHAR(10),
              '- Nacen «Sin activar»: no sirven ni mueven dinero. Al venderla, busca su código o escanea el QR y toca «Activar».', CHAR(10),
              '- Si se pierden tarjetas sin vender, puedes anularlas todas juntas.', CHAR(10), CHAR(10),
              'También puedes regalar gift cards de cortesía (sorteos, cumpleaños, compensaciones): no entra dinero y, cuando las usan, el reporte de Ganancias lo cuenta como descuento.'),
       'nuevo', 'gift-cards.view', '/admin/gift-cards/lotes', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-24-gift-card-lotes');

-- Fin del script.
