/* Only the neutral offline screen is stored. Business pages and files stay on the network. */
const OFFLINE_CACHE = 'company-pwa-offline-v1';
const OFFLINE_PAGE = '/offline.html';
self.addEventListener('install', event => {
    event.waitUntil(caches.open(OFFLINE_CACHE).then(cache => cache.add(new Request(OFFLINE_PAGE, {cache: 'reload'}))));
});
self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(keys => Promise.all(keys
        .filter(key => key.startsWith('company-pwa-offline-') && key !== OFFLINE_CACHE)
        .map(key => caches.delete(key)))));
});
self.addEventListener('fetch', event => {
    // Never replay writes or intercept API, authentication callbacks, downloads or other origins.
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || event.request.mode !== 'navigate' || url.origin !== self.location.origin
        || /\/(callback|download|export|pdf)(\/|$)/i.test(url.pathname)) return;
    event.respondWith(fetch(event.request).catch(async () => {
        const page = await caches.match(OFFLINE_PAGE, {cacheName: OFFLINE_CACHE});
        return new Response(page ? await page.text() : 'Brak połączenia z internetem. Spróbuj ponownie.', {
            status: 503, headers: {'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store'}
        });
    }));
});
