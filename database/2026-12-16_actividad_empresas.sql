-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-14_notificaciones.sql                               ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Actividad de las empresas (Plataforma › Empresas)
--
--  - users.last_login_at / last_login_via  Último inicio de sesión del
--      usuario y por dónde entró: 'web' o 'app'.
--  - company_user.last_seen_at / last_seen_via  Último uso del sistema de
--      ese usuario en esa empresa (web o app). Se actualiza como mucho cada
--      5 minutos mientras el usuario trabaja. Con esto el super admin ve
--      qué salones usan Glamora y cuáles lo dejaron.
--
--  Las columnas empiezan vacías: el último acceso aparece a medida que cada
--  usuario vuelve a entrar. Mientras tanto la actividad se calcula con el
--  último registro creado (venta, cita, cliente…), que ya existe.
--
--  Por qué es seguro repetirlo: las columnas y el índice se agregan solo si
--  no existen, y no se modifican datos. Probado dos veces sobre una base de
--  prueba. Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Último inicio de sesión (users)
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `users` ADD COLUMN `last_login_at` DATETIME NULL DEFAULT NULL COMMENT ''último inicio de sesión''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_login_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `users` ADD COLUMN `last_login_via` VARCHAR(10) NULL DEFAULT NULL COMMENT ''web | app''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_login_via');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Último uso por empresa (company_user)
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_user` ADD COLUMN `last_seen_at` DATETIME NULL DEFAULT NULL COMMENT ''último uso del sistema en esta empresa''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_user' AND COLUMN_NAME = 'last_seen_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_user` ADD COLUMN `last_seen_via` VARCHAR(10) NULL DEFAULT NULL COMMENT ''web | app''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_user' AND COLUMN_NAME = 'last_seen_via');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_user` ADD INDEX `company_user_company_last_seen_index` (`company_id`, `last_seen_at`)', 'DO 0')
           FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_user' AND INDEX_NAME = 'company_user_company_last_seen_index');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_16_000001_company_activity' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_16_000001_company_activity');

-- Fin del script.
