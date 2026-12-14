-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-07_reglas_redondeo.sql                              ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · De la cita al cobro
--
--  - appointments.sale_id  la venta con que se cobró la cita. Lo llena el
--      punto de venta (web y app) al cobrar desde la cita, que además la
--      deja «Completada». Si la venta se anula vuelve a NULL (sin cobrar).
--  - El estado nuevo «en_atencion» (En atención) no necesita cambios:
--      appointments.status es texto.
--
--  Por qué es seguro repetirlo: la columna, el índice y la llave foránea se
--  agregan solo si no existen, y no se modifican datos. Probado dos veces
--  sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Columna
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `appointments` ADD COLUMN `sale_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''venta con que se cobró la cita'' AFTER `price`', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appointments' AND COLUMN_NAME = 'sale_id');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 2. Índice
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `appointments` ADD INDEX `appointments_sale_id_index` (`sale_id`)', 'DO 0')
           FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appointments' AND INDEX_NAME = 'appointments_sale_id_index');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Llave foránea (si se borra la venta, la cita queda sin cobrar)
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `appointments` ADD CONSTRAINT `appointments_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE SET NULL', 'DO 0')
           FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appointments' AND CONSTRAINT_NAME = 'appointments_sale_id_foreign');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 4. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_08_000001_appointment_sale' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_08_000001_appointment_sale');

-- Fin del script.
