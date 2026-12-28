-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-24_novedad_gift_card_enlace.sql                     ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Gift cards en lote (para imprimir) y de cortesía
--
--  - gift_card_batches: lotes de tarjetas impresas por adelantado (nombre,
--      cantidad, monto fijo y vigencia en meses desde que se activa).
--  - gift_cards.batch_id: lote de la tarjeta. Una tarjeta de lote sin
--      activated_at está «Sin activar»: no sirve para pagar ni movió dinero.
--  - gift_cards.activated_at / activated_by: cuándo y quién la activó (al
--      venderla o regalarla). Las que ya existen no lo necesitan.
--  - gift_cards.is_courtesy / courtesy_reason: regalada por el salón, sin
--      cobro. Lo que se paga con ella cuenta como descuento en Ganancias.
--  - Permiso gift-cards.courtesy («Regalar gift cards»): se da a los roles
--      que pueden anular gift cards, solo la primera vez.
--
--  Por qué es seguro repetirlo: la tabla se crea si no existe, cada columna,
--  índice y llave se agrega solo si falta, y los INSERT usan NOT EXISTS. No
--  modifica datos existentes. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `gift_card_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint(20) unsigned NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'p. ej. Navidad 2026',
  `quantity` int unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL COMMENT 'monto fijo de cada tarjeta',
  `expiry_months` smallint unsigned DEFAULT NULL COMMENT 'vigencia desde que se activa; NULL = no vence',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `gift_card_batches_company_id_foreign` (`company_id`),
  CONSTRAINT `gift_card_batches_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `batch_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''lote impreso (NULL = vendida suelta)'' AFTER `branch_id`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'batch_id');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `activated_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''cuándo se vendió o regaló (las de lote sin esto están sin activar)'' AFTER `cash_movement_id`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'activated_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `activated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `activated_at`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'activated_by');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `is_courtesy` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''regalada por el salón, sin cobro'' AFTER `activated_by`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'is_courtesy');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `courtesy_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `is_courtesy`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'courtesy_reason');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD INDEX `gift_cards_batch_id_index` (`batch_id`)', 'DO 0')
           FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND INDEX_NAME = 'gift_cards_batch_id_index');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD CONSTRAINT `gift_cards_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `gift_card_batches` (`id`) ON DELETE SET NULL', 'DO 0')
           FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND CONSTRAINT_NAME = 'gift_cards_batch_id_foreign');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`)
SELECT 'Regalar gift cards', 'gift-cards.courtesy', 'gift-cards', 'Emitir o activar gift cards de cortesía (sin cobro)', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'gift-cards.courtesy');

INSERT INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.`role_id`, p.`id`
FROM `role_permission` rp
JOIN `permissions` base ON base.`id` = rp.`permission_id` AND base.`slug` = 'gift-cards.delete'
JOIN `permissions` p ON p.`slug` = 'gift-cards.courtesy'
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permission` x
    JOIN `permissions` px ON px.`id` = x.`permission_id` AND px.`slug` = 'gift-cards.courtesy'
);

-- Registro de la migración equivalente, para que `php artisan migrate` no la repita.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_24_000002_gift_card_batches' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_24_000002_gift_card_batches');

-- Fin del script.
