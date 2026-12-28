-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-23_novedad_gift_card_imagen.sql                     ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Enlace público de cada gift card
--
--  - gift_cards.share_token: código largo y aleatorio (40 letras y números)
--      que forma el enlace público /gc/<token>. Ese enlace va en el mensaje
--      de WhatsApp y WhatsApp muestra la tarjeta como vista previa. Se
--      genera solo la primera vez que se comparte la gift card; las que ya
--      existen quedan en NULL hasta entonces.
--
--  Por qué es seguro repetirlo: la columna y su índice se agregan solo si
--  no existen y el registro de la migración solo si falta. No modifica
--  datos existentes. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD COLUMN `share_token` VARCHAR(40) NULL DEFAULT NULL COMMENT ''enlace público /gc/<token> (vista previa en WhatsApp)''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND COLUMN_NAME = 'share_token');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `gift_cards` ADD UNIQUE INDEX `gift_cards_share_token_unique` (`share_token`)', 'DO 0')
           FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_cards' AND INDEX_NAME = 'gift_cards_share_token_unique');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- Registro de la migración equivalente, para que `php artisan migrate` no la repita.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_24_000001_gift_card_share_token' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_24_000001_gift_card_share_token');

-- Fin del script.
