-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_novedad_pos_cobro_modal.sql                      ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad (corrección): la columna Categoría de Productos y de
--  Existencias aparecía vacía («—») aunque el producto tuviera categoría.
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven quienes pueden ver productos (products.view).
--  - El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-23-productos-categoria', 'La categoría de los productos ya se ve en las listas',
       CONCAT('En Inventario › Productos y en Existencias, la columna «Categoría» aparecía vacía aunque el producto tuviera una asignada.', CHAR(10),
              'Ya está corregido: no hace falta volver a cargar nada, tus categorías estaban guardadas.'),
       'correccion', 'products.view', '/admin/products', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-23-productos-categoria');

-- Fin del script.
