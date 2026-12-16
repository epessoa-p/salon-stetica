-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE:                                          ##
-- ##     2026-12-16_actividad_empresas.sql                           ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: menú lateral que se oculta (barra de íconos)
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven todos los usuarios de las empresas activas (sin permiso).
--  - published_at = NOW(): cuenta como «no leída» para todos desde que se
--    ejecuta. El NOT EXISTS por `code` evita duplicarla si se repite.
--  - No tiene migración equivalente: no hay cambios de esquema.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-16-menu-plegable', 'Más espacio: oculta el menú lateral',
       CONCAT('En la web, el botón ☰ de la barra de arriba oculta el menú lateral y deja más espacio para trabajar.', CHAR(10),
              '- Con el menú oculto queda una barra angosta con el ícono de color de cada sección.', CHAR(10),
              '- Pasa el mouse o haz clic sobre un ícono para ver sus pantallas y entrar.', CHAR(10),
              '- Vuelve a tocar ☰ para mostrar el menú completo.', CHAR(10), CHAR(10),
              'Glamora recuerda tu elección en este navegador.'),
       'mejora', NULL, NULL, NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-16-menu-plegable');

-- Fin del script.
