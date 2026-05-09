// Trading Conseilleria — Service Worker
// Strategy: network-first pour les pages dynamiques (trades changent vite),
// cache-first pour les assets statiques.

const CACHE_VERSION = 'tc-v1';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const RUNTIME_CACHE = `${CACHE_VERSION}-runtime`;

const STATIC_ASSETS = [
    '/',
    '/manifest.webmanifest',
    '/icons/icon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];

// Install — pré-cache des essentials
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(STATIC_ASSETS))
            .then(() => self.skipWaiting())
    );
});

// Activate — nettoyage des vieux caches
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => !key.startsWith(CACHE_VERSION))
                    .map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

// Fetch — stratégies différentes selon le type de requête
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    // Ignore les requêtes non-GET
    if (request.method !== 'GET') return;

    // Ignore les requêtes Livewire (toujours dynamique)
    if (url.pathname.startsWith('/livewire/')) return;

    // Ignore les screenshots / API calls
    if (url.pathname.startsWith('/screenshots/')
        || url.pathname.startsWith('/followup-screenshots/')) {
        return;
    }

    // Assets statiques (build, icons, fonts) → cache-first
    if (
        url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.startsWith('/fonts/')
        || url.pathname.endsWith('.css')
        || url.pathname.endsWith('.js')
        || url.pathname.endsWith('.woff2')
    ) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // Pages HTML → network-first avec fallback cache
    if (request.mode === 'navigate') {
        event.respondWith(networkFirst(request));
        return;
    }
});

async function cacheFirst(request) {
    const cached = await caches.match(request);
    if (cached) return cached;

    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(RUNTIME_CACHE);
            cache.put(request, response.clone());
        }
        return response;
    } catch (err) {
        return caches.match('/');
    }
}

async function networkFirst(request) {
    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(RUNTIME_CACHE);
            cache.put(request, response.clone());
        }
        return response;
    } catch (err) {
        const cached = await caches.match(request);
        if (cached) return cached;
        // Offline fallback minimal
        return new Response(
            `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Offline</title>
            <style>body{font-family:ui-monospace,monospace;background:#0a0a0a;color:#fafaf7;padding:2rem;text-align:center;}
            h1{font-size:3rem;font-weight:300;margin:2rem 0 1rem;}
            p{color:#a8a29e;}</style></head>
            <body><h1>OFFLINE</h1>
            <p>Pas de connexion. Reviens plus tard pour analyser des trades.</p>
            </body></html>`,
            { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }
}
