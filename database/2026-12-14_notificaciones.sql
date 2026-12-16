-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-08_cita_venta.sql                                   ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Campanita de notificaciones
--
--  - system_updates  Novedades de Glamora: las actualizaciones del sistema.
--      Son de la plataforma (sin company_id): las ve cada usuario de las
--      empresas activas. `code` es único y hace que el INSERT de cada
--      novedad se pueda repetir sin duplicarla. Si `permission` tiene un
--      permiso (p. ej. reports.view), solo la ve quien lo tiene.
--  - users.updates_seen_at  Hasta cuándo vio las novedades el usuario: las
--      publicadas después cuentan como «no leídas» en la campanita.
--  - company_settings.notification_groups  Qué grupos de avisos apagó el
--      salón (JSON, p. ej. {"dinero":false}). NULL = todos encendidos.
--  - Las dos primeras novedades: la campanita y los reportes nuevos.
--
--  Los avisos del salón (stock bajo, citas sin cobrar, etc.) no se guardan:
--  se calculan en el momento.
--
--  Por qué es seguro repetirlo: la tabla y las columnas se crean solo si no
--  existen y cada novedad se inserta solo si su `code` no está. No modifica
--  datos existentes. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Tabla de novedades
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_updates` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(60) NOT NULL COMMENT 'clave única: AAAA-MM-DD-tema',
  `title` VARCHAR(150) NOT NULL,
  `body` TEXT NULL DEFAULT NULL COMMENT 'párrafos; las líneas que empiezan con «- » son viñetas',
  `kind` VARCHAR(20) NOT NULL DEFAULT 'nuevo' COMMENT 'nuevo | mejora | correccion',
  `permission` VARCHAR(100) NULL DEFAULT NULL COMMENT 'si se llena, solo la ve quien tiene ese permiso',
  `link` VARCHAR(255) NULL DEFAULT NULL COMMENT 'ruta (p. ej. /admin/reports) o URL para «Ver más»',
  `published_at` DATETIME NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `system_updates_code_unique` (`code`),
  KEY `system_updates_published_at_index` (`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Columnas
-- ---------------------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `users` ADD COLUMN `updates_seen_at` DATETIME NULL DEFAULT NULL COMMENT ''hasta cuándo vio las novedades''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'updates_seen_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `company_settings` ADD COLUMN `notification_groups` TEXT NULL DEFAULT NULL COMMENT ''grupos de avisos apagados (JSON); NULL = todos''', 'DO 0')
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_settings' AND COLUMN_NAME = 'notification_groups');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;

-- ---------------------------------------------------------------------
-- 3. Novedades (cada una se inserta una sola vez, por su code)
-- ---------------------------------------------------------------------
INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-14-campanita', 'Nueva campanita de notificaciones',
       CONCAT('Arriba a la derecha (en la web y en la app) está la campanita. Te avisa de lo que hay que atender hoy, según lo que puedes ver:', CHAR(10),
              '- Productos con stock bajo o agotados.', CHAR(10),
              '- Citas atendidas sin cobrar y citas sin confirmar.', CHAR(10),
              '- Cajas que quedaron abiertas, cuentas por cobrar o por pagar vencidas y el tipo de cambio del día.', CHAR(10),
              '- Cumpleaños de hoy y el vencimiento de la suscripción.', CHAR(10), CHAR(10),
              'Los avisos desaparecen solos cuando se resuelven. Quien administra el salón puede apagar grupos de avisos en Configuración › Preferencias. En la pestaña «Novedades» verás cada mejora de Glamora.'),
       'nuevo', NULL, NULL, '2026-12-14 08:00:00', 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-14-campanita');

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-14-reportes-clientes-compras', 'Reportes de clientes y compras, y descarga en Excel',
       CONCAT('Los reportes traen más información:', CHAR(10),
              '- Clientes: nuevos y recurrentes, comparación con el período anterior y «Clientes en riesgo» (frecuentes que no vienen hace más de 60 días), con WhatsApp para invitarlos a volver.', CHAR(10),
              '- Compras: devoluciones a proveedores, cuentas por pagar y cuentas vencidas por proveedor.', CHAR(10),
              '- Botón «Excel» para bajar Ventas, Servicios, Clientes, Compras, Personal y Caja (también desde la app).'),
       'mejora', 'reports.view', '/admin/reports', '2026-12-14 08:00:00', 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-14-reportes-clientes-compras');

-- ---------------------------------------------------------------------
-- 4. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_14_000001_notifications' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_14_000001_notifications');

-- Fin del script.
