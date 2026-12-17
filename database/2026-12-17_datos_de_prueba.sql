-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-16_novedad_menu_plegable.sql                        ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Generador de datos de prueba (Plataforma › Datos de prueba)
--
--  Solo para el super admin. Genera ventas, citas, compras, gastos y
--  clientes en una empresa marcada como «demo», y permite borrar después
--  todo lo generado sin tocar lo demás.
--
--  - companies.is_demo  1 = empresa de demostración. Solo en estas se pueden
--      generar datos. Todas las empresas existentes quedan en 0.
--  - demo_batches  Cada generación (lote): empresa, rango de fechas, qué se
--      pidió y qué se generó.
--  - demo_batch_records  Lo que hizo cada lote, para poder deshacerlo:
--      · column_name NULL  → fila creada por el lote (se borra).
--      · column_name con valor → cuánto cambió una columna numérica de una
--        fila que ya existía (p. ej. el stock de un producto); al borrar el
--        lote se resta ese delta.
--
--  Por qué es seguro repetirlo: la columna y las tablas se crean solo si no
--  existen y no se modifican datos. Probado dos veces sobre una base de
--  prueba. Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Empresa de demostración (companies.is_demo)
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `companies` ADD COLUMN `is_demo` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = empresa de demostración: admite datos de prueba''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'is_demo');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Lotes de datos de prueba
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demo_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` BIGINT UNSIGNED NOT NULL,
  `date_from` DATE NOT NULL,
  `date_to` DATE NOT NULL,
  `options` TEXT NULL COMMENT 'JSON: qué se pidió (tipo => cantidad)',
  `summary` TEXT NULL COMMENT 'JSON: qué se generó y qué se omitió',
  `records_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `demo_batches_company_id_index` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Registro de lo que hizo cada lote (para borrarlo)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demo_batch_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `demo_batch_id` BIGINT UNSIGNED NOT NULL,
  `table_name` VARCHAR(64) NOT NULL,
  `record_id` BIGINT UNSIGNED NOT NULL,
  `column_name` VARCHAR(64) NULL DEFAULT NULL COMMENT 'NULL = fila creada; si no, columna numérica que cambió',
  `delta` DECIMAL(18,4) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `demo_batch_records_demo_batch_id_index` (`demo_batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_17_000001_demo_data' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_17_000001_demo_data');

-- Fin del script.
