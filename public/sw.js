/*
 * Service worker de Glamora (PWA).
 *
 * - Las páginas NO se guardan en caché: son multiempresa y con sesión, así que
 *   siempre se piden a la red. Sin conexión se muestra /offline.html.
 * - /images y /js: se sirven de la caché y se actualizan desde la red
 *   (stale-while-revalidate), para que la app abra rápido.
 * - Todo lo demás (POST, API, otros dominios) no pasa por aquí.
 *
 * Al cambiar este archivo, sube CACHE_VERSION para borrar las cachés viejas.
 */
const CACHE_VERSION = 'glamora-v1';
const PRECACHE = [
    '/offline.html',
    '/images/brand/favicon.png',
    '/images/brand/glamora-icon-192.png',
    '/images/brand/glamora-full-sm.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_VERSION).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE_VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Páginas: siempre de la red; sin conexión, la página de aviso.
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }

    // Recursos estáticos propios.
    if (url.pathname.startsWith('/images/') || url.pathname.startsWith('/js/')) {
        event.respondWith(
            caches.open(CACHE_VERSION).then((cache) =>
                cache.match(req).then((cached) => {
                    const network = fetch(req)
                        .then((res) => {
                            if (res.ok) cache.put(req, res.clone());
                            return res;
                        })
                        .catch(() => cached);
                    return cached || network;
                })
            )
        );
    }
});
