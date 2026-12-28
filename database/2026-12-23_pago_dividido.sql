-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_novedad_gift_cards.sql                           ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Pago dividido en el Punto de Venta
--
--  - company_settings.split_payments: si está en 1, el POS (web y app)
--      permite repartir un cobro entre varias formas de pago aunque el
--      salón cobre en una sola moneda (por ejemplo, parte en efectivo y
--      parte con tarjeta). Con monedas adicionales ya se podía siempre.
--      Empieza apagado: cada salón lo enciende en Preferencias.
--
--  Por qué es seguro repetirlo: la columna se agrega solo si no existe y el
--  registro de la migración solo si falta. No modifica datos existentes.
--  Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_settings` ADD COLUMN `split_payments` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''permite dividir un cobro en varias formas de pago''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'split_payments');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- Registro de la migración equivalente, para que `php artisan migrate` no la repita.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_23_000002_split_payments' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_23_000002_split_payments');

-- Fin del script.
