-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_multimoneda_2_cobro_divisas.sql                  ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Multimoneda, etapa 3: caja por moneda
--
--  - cash_sessions.opening_amounts  fondo inicial de cada moneda adicional
--      que se cobra en efectivo (JSON, p. ej. {"VES": 500}). El de la moneda
--      base sigue en opening_amount.
--  - cash_sessions.closing_amounts  el arqueo de cada moneda adicional al
--      cerrar: esperado, contado, diferencia y, si se contó por billetes, el
--      detalle (JSON). El de la moneda base sigue en closing_amount,
--      expected_amount y difference, así los reportes actuales no cambian.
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
-- 1. Fondo y arqueo por moneda
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_sessions' AND COLUMN_NAME = 'opening_amounts') = 0,
    'ALTER TABLE `cash_sessions` ADD COLUMN `opening_amounts` TEXT NULL AFTER `opening_amount`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_sessions' AND COLUMN_NAME = 'closing_amounts') = 0,
    'ALTER TABLE `cash_sessions` ADD COLUMN `closing_amounts` TEXT NULL AFTER `closing_count`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000005_multicurrency_cash' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000005_multicurrency_cash');
