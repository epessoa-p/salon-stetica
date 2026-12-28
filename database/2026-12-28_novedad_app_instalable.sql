-- #####################################################################
-- ##                                                                 ##
-- ##   SEGURO DE REEJECUTAR: SI                                      ##
-- ##   EJECUTAR DESPUES DE: (ninguno; no depende de otro script)     ##
-- ##                                                                 ##
-- #####################################################################
--
--  Glamora · Novedad: Glamora se puede instalar en el celular (PWA).
--
--  - Solo agrega la novedad a la campanita; no cambia tablas.
--  - La ven todos los usuarios (permission NULL).
--  - El NOT EXISTS por `code` evita duplicarla si se repite (si ya se
--      ejecutó antes, no se actualiza el texto).
--  - No tiene migración equivalente: no hay cambios de esquema.
--  - Requiere subir también los archivos nuevos de public/ (manifest.webmanifest,
--      sw.js, offline.html, js/pwa.js, images/brand/pwa/ y el .htaccess) y que
--      el sitio se sirva con HTTPS.

INSERT INTO `system_updates` (`code`, `title`, `body`, `kind`, `permission`, `link`, `published_at`, `active`, `created_at`, `updated_at`)
SELECT '2026-12-28-app-instalable', 'Instala Glamora en tu celular',
       CONCAT('Ahora puedes tener Glamora en la pantalla de inicio de tu teléfono o tablet, como una app.', CHAR(10), CHAR(10),
              '- Android: toca el ícono de tu perfil (arriba a la derecha) y elige «Instalar app».', CHAR(10),
              '- iPhone o iPad: abre Glamora en Safari, toca «Instalar app» en tu perfil y sigue los pasos (Compartir › «Agregar a pantalla de inicio»).', CHAR(10),
              '- Se abre a pantalla completa, sin la barra del navegador, con tus mismos datos. Necesita internet.'),
       'nuevo', NULL, '/dashboard', NOW(), 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_updates` WHERE `code` = '2026-12-28-app-instalable');

-- Fin del script.
