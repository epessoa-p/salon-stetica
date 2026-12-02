-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-11-30_cuenta_destino_formas_de_pago.sql                ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Imágenes del catálogo y catálogo público
--
--  - services, products, combos, service_packages:
--      image            ruta de la imagen en el disco público (NULL = sin imagen)
--      show_in_catalog  1 = aparece en el catálogo público (por defecto, sí)
--  - company_settings:
--      catalog_enabled  1 = catálogo publicado. Por defecto 0: ninguna
--                       empresa queda publicada sin decidirlo.
--      catalog_slug     enlace público: /catalogo/{slug} (único)
--      catalog_whatsapp número para consultas (NULL = teléfono de la empresa)
--      catalog_message  frase de bienvenida de la portada
--
--  No modifica datos existentes: solo agrega columnas y un índice.
--
--  Por qué es seguro repetirlo: cada columna y el índice comprueban antes
--  si existen. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
--  Orden en producción: 1) este script, 2) git pull,
--  3) composer install --no-dev, 4) php artisan optimize:clear
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Imagen y visibilidad en el catálogo: services
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'image') = 0,
    'ALTER TABLE `services` ADD COLUMN `image` VARCHAR(255) NULL AFTER `description`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'show_in_catalog') = 0,
    'ALTER TABLE `services` ADD COLUMN `show_in_catalog` TINYINT(1) NOT NULL DEFAULT 1 AFTER `image`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Imagen y visibilidad en el catálogo: products
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'image') = 0,
    'ALTER TABLE `products` ADD COLUMN `image` VARCHAR(255) NULL AFTER `description`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'show_in_catalog') = 0,
    'ALTER TABLE `products` ADD COLUMN `show_in_catalog` TINYINT(1) NOT NULL DEFAULT 1 AFTER `image`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Imagen y visibilidad en el catálogo: combos
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'combos' AND COLUMN_NAME = 'image') = 0,
    'ALTER TABLE `combos` ADD COLUMN `image` VARCHAR(255) NULL AFTER `description`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'combos' AND COLUMN_NAME = 'show_in_catalog') = 0,
    'ALTER TABLE `combos` ADD COLUMN `show_in_catalog` TINYINT(1) NOT NULL DEFAULT 1 AFTER `image`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 4. Imagen y visibilidad en el catálogo: service_packages
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'service_packages' AND COLUMN_NAME = 'image') = 0,
    'ALTER TABLE `service_packages` ADD COLUMN `image` VARCHAR(255) NULL AFTER `description`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'service_packages' AND COLUMN_NAME = 'show_in_catalog') = 0,
    'ALTER TABLE `service_packages` ADD COLUMN `show_in_catalog` TINYINT(1) NOT NULL DEFAULT 1 AFTER `image`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 5. Catálogo público de la empresa
-- ---------------------------------------------------------------------
SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'catalog_enabled') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `catalog_enabled` TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'catalog_slug') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `catalog_slug` VARCHAR(80) NULL AFTER `catalog_enabled`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'catalog_whatsapp') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `catalog_whatsapp` VARCHAR(30) NULL AFTER `catalog_slug`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'catalog_message') = 0,
    'ALTER TABLE `company_settings` ADD COLUMN `catalog_message` VARCHAR(255) NULL AFTER `catalog_whatsapp`',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND INDEX_NAME = 'company_settings_catalog_slug_unique') = 0,
    'ALTER TABLE `company_settings` ADD UNIQUE INDEX `company_settings_catalog_slug_unique` (`catalog_slug`)',
    'SELECT 1'));
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 6. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_01_000001_public_catalog_images' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_01_000001_public_catalog_images');
