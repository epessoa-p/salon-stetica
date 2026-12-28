-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-22_novedad_cita_sucursal.sql                        ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: Punto de Venta con carrito simple y ventana de cobro.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden vender (sales.create).
--  - El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-23-pos-cobro-modal', 'Punto de Venta más simple: cobro en una ventana',
       CONCAT('El carrito ahora muestra solo lo que vendes: cliente, profesional, servicios y productos, y el total.', CHAR(10),
              'Al pulsar «Cobrar» (o Ctrl + Enter) se abre la ventana de cobro:', CHAR(10),
              '- El monto a cobrar en grande, con descuentos, cupón, puntos y saldo a favor.', CHAR(10),
              '- Propina con botones rápidos de 5, 10 y 15 %.', CHAR(10),
              '- Forma de pago, montos rápidos en efectivo y el vuelto a la vista.', CHAR(10),
              '- La caja y las notas.', CHAR(10), CHAR(10),
              'Pulsa «Confirmar cobro» (o Ctrl + Enter otra vez) para terminar.'),
       'mejora', 'sales.create', '/admin/sales/pos', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-23-pos-cobro-modal');

-- Fin del script.
