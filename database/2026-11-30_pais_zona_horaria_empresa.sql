-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE: 2026-11-07_formas_de_pago_arqueo_efectivo.sql
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · País y zona horaria de cada empresa
--
--  - company_settings.country: país de la empresa (código ISO de 2 letras,
--    p. ej. BO, AR, VE). Sirve para proponer moneda y zona horaria.
--  - company_settings.timezone: zona horaria del salón (p. ej.
--    America/Caracas). El sistema trabaja con esa hora: "hoy", la agenda,
--    la caja, la asistencia y los reportes.
--
--  Las empresas que ya existen quedan con NULL = hora de Bolivia
--  (America/La_Paz), es decir, exactamente como hasta ahora. No se mueve
--  ningún dato.
--
--  Por qué es seguro repetirlo: cada columna comprueba antes si existe.
--  Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
--  Orden en producción: 1) este script, 2) git pull, 3) php artisan optimize:clear
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1. País
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'country') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `country` CHAR(2) NULL AFTER `currency_symbol`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Zona horaria (NULL = America/La_Paz)
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'timezone') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `timezone` VARCHAR(64) NULL AFTER `country`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_11_30_000001_company_country_timezone' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_000001_company_country_timezone');
