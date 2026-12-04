-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_multimoneda_3_caja_por_moneda.sql                ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Multimoneda, etapa 4: comisiones en la moneda del cobro
--
--  - commissions.fx_currency / fx_rate / fx_amount  la parte de una comisión
--      que se paga en otra moneda (la misma en que pagó la clienta), con el
--      cambio del cobro. amount sigue en la moneda base: los reportes no cambian.
--  - commission_settlements.currency / fx_total  la moneda en que se pagó una
--      liquidación y su total en esa moneda. NULL = moneda base.
--
--  No modifica datos existentes.
--
--  Por qué es seguro repetirlo: cada columna comprueba antes si ya está.
--  Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Moneda de cada comisión y de cada liquidación
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commissions' AND COLUMN_NAME = 'fx_currency') = 0,
    'ALTER TABLE `commissions` ADD COLUMN `fx_currency` VARCHAR(10) NULL AFTER `amount`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commissions' AND COLUMN_NAME = 'fx_rate') = 0,
    'ALTER TABLE `commissions` ADD COLUMN `fx_rate` DECIMAL(20,8) NULL AFTER `fx_currency`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commissions' AND COLUMN_NAME = 'fx_amount') = 0,
    'ALTER TABLE `commissions` ADD COLUMN `fx_amount` DECIMAL(14,2) NULL AFTER `fx_rate`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commission_settlements' AND COLUMN_NAME = 'currency') = 0,
    'ALTER TABLE `commission_settlements` ADD COLUMN `currency` VARCHAR(10) NULL AFTER `total`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commission_settlements' AND COLUMN_NAME = 'fx_total') = 0,
    'ALTER TABLE `commission_settlements` ADD COLUMN `fx_total` DECIMAL(14,2) NULL AFTER `currency`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000006_multicurrency_commissions' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000006_multicurrency_commissions');
