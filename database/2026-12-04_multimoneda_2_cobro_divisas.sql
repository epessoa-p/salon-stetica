-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_sucursal_fija_permiso.sql                        ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Multimoneda, etapa 2: cobrar en varias monedas y pago mixto
--
--  - sale_payments  cada pago de una venta: forma de pago, lo aplicado a la
--      venta en la moneda base (amount, con su parte de propina en tip), y si
--      la forma es de otra moneda, la moneda, el tipo de cambio usado y el
--      monto en esa moneda (fx_*). «tendered» es lo que entregó la clienta
--      (con vuelto). Una fila kind='vuelto' guarda el vuelto que se dio.
--      Las ventas anteriores no tienen filas: se leen como un pago único.
--  - cash_movements, receivable_payments, account_movements: fx_currency,
--      fx_rate (cuánto vale 1 unidad en la base) y fx_amount (el monto en esa
--      moneda). NULL = moneda base. amount sigue siempre en la moneda base,
--      así los reportes actuales no cambian.
--
--  No modifica datos existentes.
--
--  Por qué es seguro repetirlo: la tabla se crea solo si no existe y cada
--  columna comprueba antes si ya está. Probado dos veces sobre una base de
--  prueba. Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Pagos de cada venta
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sale_payments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `sale_id` BIGINT UNSIGNED NOT NULL,
    `kind` VARCHAR(10) NOT NULL DEFAULT 'pago',
    `payment_method` VARCHAR(50) NOT NULL,
    `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `tip` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `tendered` DECIMAL(14,2) NULL,
    `fx_currency` VARCHAR(10) NULL,
    `fx_rate` DECIMAL(20,8) NULL,
    `fx_amount` DECIMAL(14,2) NULL,
    `fx_tendered` DECIMAL(14,2) NULL,
    `cash_movement_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    KEY `sale_payments_sale_id_index` (`sale_id`),
    KEY `sale_payments_company_method_index` (`company_id`, `payment_method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Moneda real de cada movimiento de dinero
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_movements' AND COLUMN_NAME = 'fx_currency') = 0,
    'ALTER TABLE `cash_movements` ADD COLUMN `fx_currency` VARCHAR(10) NULL AFTER `amount`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_movements' AND COLUMN_NAME = 'fx_rate') = 0,
    'ALTER TABLE `cash_movements` ADD COLUMN `fx_rate` DECIMAL(20,8) NULL AFTER `fx_currency`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_movements' AND COLUMN_NAME = 'fx_amount') = 0,
    'ALTER TABLE `cash_movements` ADD COLUMN `fx_amount` DECIMAL(14,2) NULL AFTER `fx_rate`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'receivable_payments' AND COLUMN_NAME = 'fx_currency') = 0,
    'ALTER TABLE `receivable_payments` ADD COLUMN `fx_currency` VARCHAR(10) NULL AFTER `amount`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'receivable_payments' AND COLUMN_NAME = 'fx_rate') = 0,
    'ALTER TABLE `receivable_payments` ADD COLUMN `fx_rate` DECIMAL(20,8) NULL AFTER `fx_currency`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'receivable_payments' AND COLUMN_NAME = 'fx_amount') = 0,
    'ALTER TABLE `receivable_payments` ADD COLUMN `fx_amount` DECIMAL(14,2) NULL AFTER `fx_rate`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_movements' AND COLUMN_NAME = 'fx_currency') = 0,
    'ALTER TABLE `account_movements` ADD COLUMN `fx_currency` VARCHAR(10) NULL AFTER `amount`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_movements' AND COLUMN_NAME = 'fx_rate') = 0,
    'ALTER TABLE `account_movements` ADD COLUMN `fx_rate` DECIMAL(20,8) NULL AFTER `fx_currency`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_movements' AND COLUMN_NAME = 'fx_amount') = 0,
    'ALTER TABLE `account_movements` ADD COLUMN `fx_amount` DECIMAL(14,2) NULL AFTER `fx_rate`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000004_multicurrency_payments' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000004_multicurrency_payments');
