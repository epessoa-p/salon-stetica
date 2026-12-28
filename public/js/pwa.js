/*
 * Glamora como app instalable (PWA).
 *
 * - Registra el service worker (/sw.js).
 * - Muestra los elementos [data-pwa-install] (ocultos con .d-none) solo
 *   donde se puede instalar:
 *     · Android / Chrome / Edge: cuando el navegador lanza beforeinstallprompt;
 *       el clic abre el diálogo nativo de instalación.
 *     · iPhone / iPad (Safari): no hay diálogo nativo; el clic muestra los
 *       pasos «Compartir → Agregar a pantalla de inicio».
 * - Si Glamora ya corre instalada, no muestra nada.
 */
(function () {
    'use strict';

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }

    var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
        || window.navigator.standalone === true;
    if (standalone) return;

    var ua = window.navigator.userAgent || '';
    // iPadOS se presenta como Mac: se distingue por la pantalla táctil.
    var isIos = /iphone|ipad|ipod/i.test(ua) || (/macintosh/i.test(ua) && navigator.maxTouchPoints > 1);
    var deferred = null;

    function buttons() {
        return document.querySelectorAll('[data-pwa-install]');
    }

    function show(visible) {
        buttons().forEach(function (el) { el.classList.toggle('d-none', !visible); });
    }

    function iosHelp() {
        var old = document.getElementById('pwaIosHelp');
        if (old) old.remove();

        var wrap = document.createElement('div');
        wrap.id = 'pwaIosHelp';
        wrap.setAttribute('role', 'dialog');
        wrap.setAttribute('aria-modal', 'true');
        wrap.style.cssText = 'position:fixed;inset:0;z-index:3000;background:rgba(17,24,39,.55);display:flex;align-items:flex-end;justify-content:center;padding:16px;';
        wrap.innerHTML =
            '<div style="background:#fff;border-radius:16px;max-width:400px;width:100%;padding:22px 20px 18px;box-shadow:0 12px 40px rgba(0,0,0,.25);font-size:15px;color:#374151;">' +
                '<div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;">' +
                    '<img src="/images/brand/glamora-icon-192.png" alt="" style="width:44px;height:44px;border-radius:10px;">' +
                    '<div><div style="font-weight:700;font-size:17px;color:#A85585;">Instalar Glamora</div>' +
                    '<div style="font-size:13px;color:#6b7280;">En tu pantalla de inicio, como una app.</div></div>' +
                '</div>' +
                '<ol style="padding-left:20px;margin:0 0 16px;line-height:1.7;">' +
                    '<li>Abre esta página en <b>Safari</b>.</li>' +
                    '<li>Toca <b>Compartir</b> <span aria-hidden="true" style="display:inline-block;border:1px solid #d1d5db;border-radius:6px;padding:0 6px;">&#x2B06;&#xFE0E;</span> en la barra de Safari.</li>' +
                    '<li>Elige <b>«Agregar a pantalla de inicio»</b> y luego <b>Agregar</b>.</li>' +
                '</ol>' +
                '<button type="button" data-pwa-close style="width:100%;background:#A85585;color:#fff;border:0;border-radius:8px;padding:10px;font-size:15px;">Entendido</button>' +
            '</div>';
        wrap.addEventListener('click', function (e) {
            if (e.target === wrap || e.target.hasAttribute('data-pwa-close')) wrap.remove();
        });
        document.body.appendChild(wrap);
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferred = e;
        show(true);
    });

    window.addEventListener('appinstalled', function () {
        deferred = null;
        show(false);
    });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-pwa-install]') : null;
        if (!btn) return;
        e.preventDefault();
        if (deferred) {
            deferred.prompt();
            deferred.userChoice.finally(function () { deferred = null; show(false); });
        } else if (isIos) {
            iosHelp();
        }
    });

    if (isIos) {
        document.addEventListener('DOMContentLoaded', function () { show(true); });
        if (document.readyState !== 'loading') show(true);
    }
})();
