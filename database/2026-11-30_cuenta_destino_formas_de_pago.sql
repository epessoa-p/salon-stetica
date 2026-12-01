-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE: 2026-11-30_pais_zona_horaria_empresa.sql ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Cuenta destino de cada forma de pago y caja obligatoria
--
--  - payment_methods.financial_account_id: cuenta de Tesorería a la que va
--    lo cobrado (o pagado) con esa forma, p. ej. QR → BANCO. NULL = ninguna:
--    queda solo en el turno de caja, como hasta ahora. El efectivo nunca
--    tiene cuenta destino: su dinero está en el cajón.
--  - company_settings.require_cash_session = 1 en todas las empresas: todo
--    movimiento de dinero exige una caja abierta (o una cuenta). El sistema
--    ya lo aplica siempre; esto solo deja la columna coherente.
--
--  A las empresas que ya existen NO se les asigna cuenta destino: cada una
--  la elige en Formas de pago. Lo cobrado antes no se mueve.
--
--  Por qué es seguro repetirlo: la columna y el índice comprueban antes si
--  existen y la actualización solo cambia lo que falta.
--  Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
--  Orden en producción: 1) este script, 2) git pull, 3) php artisan optimize:clear
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1. Cuenta destino de la forma de pago
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'financial_account_id') = 0,
    'ALTER TABLE `payment_methods` ADD COLUMN `financial_account_id` BIGINT UNSIGNED NULL AFTER `affects_cash`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND INDEX_NAME = 'payment_methods_financial_account_id_index') = 0,
    'ALTER TABLE `payment_methods` ADD INDEX `payment_methods_financial_account_id_index` (`financial_account_id`)',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Caja abierta obligatoria en todas las empresas
-- ---------------------------------------------------------------------
UPDATE `company_settings` SET `require_cash_session` = 1 WHERE `require_cash_session` = 0;

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_11_30_000002_payment_method_destination_account' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_000002_payment_method_destination_account');
