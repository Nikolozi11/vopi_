// push-შეტყობინებებს (მაღვიძარა) და მათზე დაჭერას ამუშავებს ეს ფაილი:
importScripts('/vopi-push-handler.js');

const CACHE_NAME = 'vopi-offline-v1';
const OFFLINE_URL = '/offline.html';

// ინსტალაციისას ვინახავთ offline.html-ს ქეშში
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.add(OFFLINE_URL))
    );
    self.skipWaiting();
});

// აქტივაციისას ვშლით ძველ ქეშებს (თუ ვერსიას შეცვლი)
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

// PWA საძირკველი: ქსელი პირველია; თუ ქსელი არ არის, ვცდილობთ ქეშს, ბოლოს კი ვაბრუნებთ offline.html-ს
self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);

    // მხოლოდ ჩვენი საიტის GET მოთხოვნები; Livewire, API და მაღვიძარას ბმულები ხელუხლებელია
    if (req.method !== 'GET' || url.origin !== self.location.origin) return;
    if (/^\/(livewire|alarm|cron|api)\b/.test(url.pathname)) return;

    event.respondWith(
        fetch(req).catch(async () => {
            const cached = await caches.match(req);
            if (cached) return cached;

            if (req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html')) {
                const offlinePage = await caches.match(OFFLINE_URL);
                if (offlinePage) return offlinePage;
            }

            return new Response('', { status: 503 });
        })
    );
});
