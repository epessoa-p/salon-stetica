-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-01_catalogo_publico_imagenes.sql                    ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Multimoneda, etapa 1: monedas y tipo de cambio diario
--
--  - company_settings.extra_currencies  monedas que el salón también acepta
--      (JSON, p. ej. ["USD","USDT"]). NULL = solo la moneda base. Las activa
--      el administrador de la plataforma en Editar empresa.
--  - company_settings.commission_in_payment_currency  1 = la comisión se
--      paga en la moneda en que pagó la clienta (se usa en la etapa 4).
--  - exchange_rates  tipo de cambio de cada día: cuánto vale 1 unidad de la
--      moneda en la moneda base. quoted_as y quoted_value guardan el valor
--      tal como se cargó (p. ej. 1 USD = 36,50 Bs), para convertir sin redondeos.
--  - payment_methods.currency / financial_accounts.currency  moneda de la
--      forma de pago o de la cuenta. NULL = moneda base.
--  - Permiso exchange_rates.edit (cargar el tipo de cambio) para los roles
--      que pueden abrir caja.
--
--  No modifica datos existentes: todo lo actual queda en la moneda base.
--
--  Por qué es seguro repetirlo: cada columna, la tabla y los permisos
--  comprueban antes si existen. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Monedas adicionales y comisión en la moneda del cobro
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'extra_currencies') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `extra_currencies` TEXT NULL',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'commission_in_payment_currency') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `commission_in_payment_currency` TINYINT(1) NOT NULL DEFAULT 1 AFTER `extra_currencies`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Tipo de cambio diario
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `exchange_rates` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `currency` VARCHAR(10) NOT NULL,
    `rate_date` DATE NOT NULL,
    `rate` DECIMAL(20,8) NOT NULL,
    `quoted_as` VARCHAR(10) NOT NULL DEFAULT 'foreign',
    `quoted_value` DECIMAL(20,8) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `exchange_rates_company_currency_date_unique` (`company_id`, `currency`, `rate_date`),
    KEY `exchange_rates_company_id_index` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'quoted_value') = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `quoted_value` DECIMAL(20,8) NULL AFTER `quoted_as`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Moneda de cada forma de pago y de cada cuenta
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'currency') = 0,
    'ALTER TABLE `payment_methods` ADD COLUMN `currency` VARCHAR(10) NULL AFTER `financial_account_id`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'financial_accounts' AND COLUMN_NAME = 'currency') = 0,
    'ALTER TABLE `financial_accounts` ADD COLUMN `currency` VARCHAR(10) NULL AFTER `type`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 4. Permiso para cargar el tipo de cambio
-- ---------------------------------------------------------------------
INSERT INTO `permissions` (`name`, `slug`, `module`, `created_at`, `updated_at`)
SELECT 'Cargar Tipo de cambio', 'exchange_rates.edit', 'exchange_rates', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'exchange_rates.edit');

INSERT INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.`role_id`, p.`id`
FROM `role_permission` rp
JOIN `permissions` base ON base.`id` = rp.`permission_id` AND base.`slug` = 'cash.open'
JOIN `permissions` p ON p.`slug` = 'exchange_rates.edit'
WHERE NOT EXISTS (SELECT 1 FROM `role_permission` x WHERE x.`role_id` = rp.`role_id` AND x.`permission_id` = p.`id`);

-- ---------------------------------------------------------------------
-- 5. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000001_multicurrency_currencies' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000001_multicurrency_currencies');
