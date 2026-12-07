-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_multimoneda_4_comisiones.sql                     ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Reglas de redondeo de montos
--
--  - company_settings.amount_step  de cuánto en cuánto se escriben los
--      montos en la moneda base: 0.01 (con centavos, el valor por defecto),
--      0.05, 0.10, 0.50 (2, 2.50, 3…) o 1 (solo enteros). Se aplica a los
--      precios de venta del catálogo y a lo que se escribe en el punto de
--      venta (precio, descuentos, propina, recibido, anticipo), en la web y
--      en la app. Se cambia en Mi empresa › Preferencias.
--
--  Por qué es seguro repetirlo: la columna se agrega solo si no existe y no
--  se modifican datos. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Columna
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_settings` ADD COLUMN `amount_step` DECIMAL(6,2) NOT NULL DEFAULT 0.01 COMMENT ''montos de cuánto en cuánto: 0.01, 0.05, 0.10, 0.50 o 1'' AFTER `receivable_default_days`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'amount_step');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_07_000001_amount_step' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_07_000001_amount_step');

-- Fin del script.
