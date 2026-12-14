const OFFLINE_CACHE = "guichi-offline-v1";
const OFFLINE_PAGE = "/sin-conexion.html";

self.addEventListener("install", (event) => {
    event.waitUntil(caches.open(OFFLINE_CACHE).then((cache) => cache.addAll([
        new Request(OFFLINE_PAGE, { cache: "reload" }),
        new Request("/guichi-mark.svg", { cache: "reload" }),
    ])));
});

self.addEventListener("activate", (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key.startsWith("guichi-offline-") && key !== OFFLINE_CACHE).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener("fetch", (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== "GET" || url.origin !== self.location.origin) return;
    // The workspace contains a session and CSRF token. Cache only the public fallback.
    if (request.mode === "navigate" && url.pathname === "/") {
        event.respondWith(fetch(request, { cache: "no-store" }).catch(async () => {
            const cache = await caches.open(OFFLINE_CACHE);
            return (await cache.match(OFFLINE_PAGE)) || Response.error();
        }));
    } else if (url.pathname === "/guichi-mark.svg" || url.pathname === OFFLINE_PAGE) {
        event.respondWith(caches.open(OFFLINE_CACHE).then((cache) => cache.match(request)).then((file) => file || fetch(request)));
    }
});
