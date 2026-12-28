-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_novedad_productos_categoria.sql                  ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Gift cards (tarjetas de regalo)
--
--  - gift_cards: cada tarjeta con su código (GC-XXXX-XXXX), monto inicial,
--      para / de / mensaje, vencimiento (NULL = no vence) y el ingreso de
--      caja con que se cobró (cash_movement_id).
--  - gift_card_movements: emisión, canjes, reversos y anulación. El saldo
--      es la suma de `amount`; nunca se guarda un acumulado.
--  - sales.gift_card_id / sales.gift_card_applied: lo pagado con gift card
--      en una venta (no entra a la caja: el dinero entró al venderla).
--  - company_settings.gift_card_months (vigencia, 0 = no vence) y
--      company_settings.gift_card_amounts (montos rápidos al vender).
--  - Permisos gift-cards.view / .create / .delete, dados la primera vez a
--      los roles que pueden cobrar (sales.create).
--
--  Por qué es seguro repetirlo: las tablas se crean con IF NOT EXISTS; las
--  columnas, índices y llaves solo si no existen; los permisos solo si no
--  existen y se reparten a los roles solo la primera vez (si después se le
--  quita a un rol, volver a ejecutarlo no se lo devuelve). No modifica
--  datos existentes. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Tablas
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `gift_cards` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint(20) unsigned NOT NULL,
  `branch_id` bigint(20) unsigned DEFAULT NULL,
  `code` varchar(20) NOT NULL COMMENT 'GC-XXXX-XXXX, único por empresa',
  `amount` decimal(14,2) NOT NULL COMMENT 'monto con que se vendió',
  `recipient_name` varchar(150) DEFAULT NULL COMMENT 'para',
  `recipient_phone` varchar(30) DEFAULT NULL,
  `sender_name` varchar(150) DEFAULT NULL COMMENT 'de',
  `message` varchar(500) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL COMMENT 'quien la compró, si es cliente',
  `expires_on` date DEFAULT NULL COMMENT 'NULL = no vence',
  `payment_method` varchar(30) DEFAULT NULL,
  `cash_movement_id` bigint(20) unsigned DEFAULT NULL COMMENT 'ingreso con que se cobró',
  `voided_at` timestamp NULL DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gift_cards_company_code_unique` (`company_id`, `code`),
  KEY `gift_cards_client_id_index` (`client_id`),
  KEY `gift_cards_cash_movement_id_index` (`cash_movement_id`),
  CONSTRAINT `gift_cards_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gift_cards_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `gift_cards_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gift_card_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint(20) unsigned NOT NULL,
  `gift_card_id` bigint(20) unsigned NOT NULL,
  `sale_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(20) NOT NULL COMMENT 'issue | use | reverse | void',
  `amount` decimal(14,2) NOT NULL COMMENT 'con signo: positivo suma saldo, negativo lo usa',
  `notes` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `gift_card_movements_card_index` (`gift_card_id`, `created_at`),
  KEY `gift_card_movements_sale_id_index` (`sale_id`),
  KEY `gift_card_movements_company_id_foreign` (`company_id`),
  CONSTRAINT `gift_card_movements_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gift_card_movements_gift_card_id_foreign` FOREIGN KEY (`gift_card_id`) REFERENCES `gift_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gift_card_movements_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Ventas: lo pagado con gift card
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `sales` ADD COLUMN `gift_card_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''gift card con que se pagó parte o todo'' AFTER `credit_applied`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'gift_card_id');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `sales` ADD COLUMN `gift_card_applied` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT ''pagado con gift card (no entra a caja)'' AFTER `gift_card_id`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'gift_card_applied');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `sales` ADD INDEX `sales_gift_card_id_index` (`gift_card_id`)', 'DO 0')
           FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND INDEX_NAME = 'sales_gift_card_id_index');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `sales` ADD CONSTRAINT `sales_gift_card_id_foreign` FOREIGN KEY (`gift_card_id`) REFERENCES `gift_cards` (`id`) ON DELETE SET NULL', 'DO 0')
           FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND CONSTRAINT_NAME = 'sales_gift_card_id_foreign');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Preferencias del salón
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_settings` ADD COLUMN `gift_card_months` SMALLINT UNSIGNED NOT NULL DEFAULT 12 COMMENT ''vigencia de las gift cards en meses (0 = no vencen)''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'gift_card_months');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_settings` ADD COLUMN `gift_card_amounts` VARCHAR(100) NULL DEFAULT ''100,200,500'' COMMENT ''montos rápidos al vender, separados por coma''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'gift_card_amounts');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 4. Permisos
-- ---------------------------------------------------------------------
INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`)
SELECT 'Ver gift cards', 'gift-cards.view', 'gift-cards', 'Ver las gift cards, su saldo y sus usos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'gift-cards.view');

INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`)
SELECT 'Vender gift cards', 'gift-cards.create', 'gift-cards', 'Vender (emitir) gift cards y cobrarlas en caja', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'gift-cards.create');

INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`)
SELECT 'Anular gift cards', 'gift-cards.delete', 'gift-cards', 'Anular una gift card sin usos y devolver su ingreso', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'gift-cards.delete');

-- A los roles que pueden cobrar (solo la primera vez, por permiso).
INSERT INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.`role_id`, p.`id`
FROM `role_permission` rp
JOIN `permissions` base ON base.`id` = rp.`permission_id` AND base.`slug` = 'sales.create'
JOIN `permissions` p ON p.`slug` IN ('gift-cards.view', 'gift-cards.create')
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permission` x
    JOIN `permissions` px ON px.`id` = x.`permission_id` AND px.`slug` = p.`slug`
);

-- Anular: a los roles que pueden anular ventas (sales.void).
INSERT INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.`role_id`, p.`id`
FROM `role_permission` rp
JOIN `permissions` base ON base.`id` = rp.`permission_id` AND base.`slug` = 'sales.void'
JOIN `permissions` p ON p.`slug` = 'gift-cards.delete'
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permission` x
    JOIN `permissions` px ON px.`id` = x.`permission_id` AND px.`slug` = 'gift-cards.delete'
);

-- ---------------------------------------------------------------------
-- 5. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_23_000001_gift_cards' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_23_000001_gift_cards');

-- Fin del script.
