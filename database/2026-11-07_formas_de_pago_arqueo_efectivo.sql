-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE: 2026-11-05_finanzas_categorias_gastos.sql##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Formas de pago y arqueo solo de efectivo
--
--  - cash_sessions.method_totals: al cerrar, foto de cada forma de pago
--    (nombre, si contó como efectivo, ingresos y egresos). Así un cierre no
--    cambia si después se edita la forma de pago. NULL = cierre anterior.
--  - cash_sessions.closing_count: conteo de billetes y monedas del cierre.
--  - company_settings.cash_close_mode: 'monto' (un solo monto, como hasta
--    ahora) o 'denominaciones' (contar billetes y monedas).
--  - company_settings.cash_denominations: lista propia; NULL = la de Bs.
--  - Efectivo siempre habilitado: en las empresas que ya configuraron sus
--    formas de pago, Efectivo existe, está activo y cuenta como efectivo.
--    Las empresas sin ninguna forma configurada no se tocan.
--
--  Los cierres ya hechos no se recalculan: conservan su esperado y su
--  diferencia.
--
--  Por qué es seguro repetirlo: cada columna comprueba antes si existe y los
--  datos solo se crean o corrigen si faltan.
--  Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1. Cierre de caja: foto por forma de pago y conteo
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_sessions' AND COLUMN_NAME = 'method_totals') = 0,
    'ALTER TABLE `cash_sessions` ADD COLUMN `method_totals` TEXT NULL AFTER `difference`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_sessions' AND COLUMN_NAME = 'closing_count') = 0,
    'ALTER TABLE `cash_sessions` ADD COLUMN `closing_count` TEXT NULL AFTER `method_totals`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;


-- ---------------------------------------------------------------------
-- 2. Preferencia: cómo se cuenta al cerrar
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'cash_close_mode') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `cash_close_mode` VARCHAR(20) NOT NULL DEFAULT ''monto'' AFTER `require_cash_session`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'cash_denominations') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `cash_denominations` TEXT NULL AFTER `cash_close_mode`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;


-- ---------------------------------------------------------------------
-- 3. Efectivo siempre habilitado
--    (solo en empresas que ya tienen formas de pago configuradas)
-- ---------------------------------------------------------------------
-- 3a. Si estaba eliminado o desactivado, vuelve y cuenta como efectivo.
UPDATE `payment_methods`
SET `deleted_at` = NULL, `active` = 1, `affects_cash` = 1, `updated_at` = NOW()
WHERE CONVERT(`code` USING utf8mb4) COLLATE utf8mb4_unicode_ci = 'efectivo'
  AND (`deleted_at` IS NOT NULL OR `active` = 0 OR `affects_cash` = 0);

-- 3b. Si no existe, se crea.
INSERT INTO `payment_methods` (`company_id`, `name`, `code`, `icon`, `affects_cash`, `is_default`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT c.`company_id`, 'Efectivo', 'efectivo', 'bi-cash-coin', 1, 0, 1, 0, NOW(), NOW()
FROM (SELECT DISTINCT `company_id` FROM `payment_methods` WHERE `company_id` IS NOT NULL) c
WHERE NOT EXISTS (
    SELECT 1 FROM `payment_methods` p
    WHERE p.`company_id` = c.`company_id`
      AND CONVERT(p.`code` USING utf8mb4) COLLATE utf8mb4_unicode_ci = 'efectivo'
);

-- 3c. Empresa sin forma predeterminada activa: queda Efectivo, y solo Efectivo.
UPDATE `payment_methods` p
JOIN (
    SELECT DISTINCT `company_id` FROM `payment_methods` x
    WHERE NOT EXISTS (
        SELECT 1 FROM `payment_methods` d
        WHERE d.`company_id` = x.`company_id` AND d.`is_default` = 1 AND d.`active` = 1 AND d.`deleted_at` IS NULL
    )
) sin ON sin.`company_id` = p.`company_id`
SET p.`is_default` = IF(CONVERT(p.`code` USING utf8mb4) COLLATE utf8mb4_unicode_ci = 'efectivo', 1, 0), p.`updated_at` = NOW();


-- ---------------------------------------------------------------------
-- 4. Registro de la migración, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_11_07_000001_payment_methods_cash_count' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_07_000001_payment_methods_cash_count');
