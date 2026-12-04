-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-04_multimoneda_1b_catalogo_monedas.sql              ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Sucursal fija por usuario
--
--  - Permiso branches.all «Ver todas las sucursales». Quien NO lo tiene y
--      tiene una sucursal asignada en su ficha de personal solo ve y opera
--      su sucursal (Panel, Agenda, Ventas, Gastos, Caja, Personal,
--      Comisiones y Reportes). Sin sucursal asignada, ve todas.
--  - Se da a los roles que hoy pueden ver Sucursales (administrador,
--      gerente…), para que nada cambie para ellos. Cajero y empleado
--      quedan con su sucursal fija.
--
--  Por qué es seguro repetirlo: el permiso se crea solo si no existe, y se
--  reparte a los roles solo la primera vez (si ningún rol lo tiene aún);
--  así, si después se lo quitas a un rol, volver a ejecutarlo no se lo
--  devuelve. Probado dos veces sobre una base de prueba.
--  Compatible con MySQL 5.7+ y MariaDB 10.2+ (sin DELIMITER).
--
--  Ejecutar completo: phpMyAdmin → pestaña SQL → pegar y ejecutar.
-- =====================================================================


SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Permiso
-- ---------------------------------------------------------------------
INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`)
SELECT 'Ver todas las sucursales', 'branches.all', 'branches',
       'Sin él, quien tiene una sucursal asignada solo ve la suya', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`slug` = 'branches.all');

-- ---------------------------------------------------------------------
-- 2. A los roles que ven Sucursales (solo la primera vez)
-- ---------------------------------------------------------------------
INSERT INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.`role_id`, p.`id`
FROM `role_permission` rp
JOIN `permissions` base ON base.`id` = rp.`permission_id` AND base.`slug` = 'branches.view'
JOIN `permissions` p ON p.`slug` = 'branches.all'
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permission` x
    JOIN `permissions` px ON px.`id` = x.`permission_id` AND px.`slug` = 'branches.all'
);

-- ---------------------------------------------------------------------
-- 3. Registro de la migración equivalente, para que `php artisan migrate`
--    no la repita
-- ---------------------------------------------------------------------
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.`migration`, n.`batch` FROM (SELECT '2026_12_04_000003_branch_lock_permission' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) n
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000003_branch_lock_permission');
