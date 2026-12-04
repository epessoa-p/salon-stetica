-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_multimoneda_1_monedas.sql                        ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Catálogo de monedas (Plataforma › Monedas)
--
--  - currencies: las monedas que la plataforma ofrece a los salones. Las
--      administra el super admin. Una con can_be_base = 1 puede ser la
--      moneda base de un salón y necesita sus billetes y monedas (bills,
--      coins: listas JSON) para el cierre de caja; con can_be_base = 0 es
--      solo de cobro (p. ej. USDT).
--  - Carga inicial: las monedas que el sistema ya traía (BOB, USD, ARS,
--      CLP, PEN, COP, MXN, EUR, VES, PYG, UYU y USDT), con sus billetes.
--
--  Cada salón sigue guardando en sus preferencias su moneda base y las que
--  acepta; este catálogo es la lista de dónde las elige.
--
--  Por qué es seguro repetirlo: la tabla se crea solo si no existe y cada
--  moneda se inserta solo si su código no está (no pisa cambios hechos
--  desde la pantalla). Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


-- Los nombres llevan acentos: la conexión debe ser UTF-8 (también desde la consola).
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Tabla del catálogo
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `currencies` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(10) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `symbol` VARCHAR(10) NOT NULL,
    `can_be_base` TINYINT(1) NOT NULL DEFAULT 1,
    `bills` TEXT NULL,
    `coins` TEXT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `currencies_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Monedas iniciales (solo las que faltan)
-- ---------------------------------------------------------------------
INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'BOB', 'Boliviano', 'Bs', 1, '[200,100,50,20,10]', '[5,2,1,0.5,0.2,0.1]', 1, 10, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'BOB');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'USD', 'Dólar estadounidense', '$', 1, '[100,50,20,10,5,1]', '[0.5,0.25,0.1,0.05,0.01]', 1, 20, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'USD');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'ARS', 'Peso argentino', '$', 1, '[20000,10000,2000,1000,500,200,100]', '[10,5,2,1]', 1, 30, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'ARS');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'CLP', 'Peso chileno', '$', 1, '[20000,10000,5000,2000,1000]', '[500,100,50,10]', 1, 40, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'CLP');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'PEN', 'Sol peruano', 'S/', 1, '[200,100,50,20,10]', '[5,2,1,0.5,0.2,0.1]', 1, 50, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'PEN');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'COP', 'Peso colombiano', '$', 1, '[100000,50000,20000,10000,5000,2000]', '[1000,500,200,100,50]', 1, 60, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'COP');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'MXN', 'Peso mexicano', '$', 1, '[1000,500,200,100,50,20]', '[10,5,2,1,0.5]', 1, 70, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'MXN');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'EUR', 'Euro', '€', 1, '[200,100,50,20,10,5]', '[2,1,0.5,0.2,0.1,0.05,0.02,0.01]', 1, 80, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'EUR');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'VES', 'Bolívar venezolano', 'Bs.', 1, '[200,100,50,20,10,5]', '[1,0.5]', 1, 90, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'VES');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'PYG', 'Guaraní paraguayo', '₲', 1, '[100000,50000,20000,10000,5000,2000]', '[1000,500,100,50]', 1, 100, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'PYG');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'UYU', 'Peso uruguayo', '$U', 1, '[2000,1000,500,200,100,50,20]', '[10,5,2,1]', 1, 110, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'UYU');

INSERT INTO `currencies` (`code`, `name`, `symbol`, `can_be_base`, `bills`, `coins`, `active`, `sort_order`, `created_at`, `updated_at`)
SELECT 'USDT', 'Tether (USDT)', 'USDT', 0, NULL, NULL, 1, 120, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `currencies` c WHERE c.`code` = 'USDT');

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000002_currencies_catalog' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000002_currencies_catalog');
