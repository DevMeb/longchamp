// Service worker du Longchamp. Il ne met JAMAIS en cache une page ou une donnée de l'application
// (noms, loyers, documents) : seulement la page « pas de connexion ». Les alertes push s'ajouteront
// ici au lot 2. Changer VERSION si l'un des FICHIERS change.
const VERSION = 'longchamp-v1';
const FICHIERS = ['/hors-ligne.html', '/icones/icone-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(FICHIERS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((noms) => Promise.all(noms.filter((nom) => nom !== VERSION).map((nom) => caches.delete(nom))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/hors-ligne.html')));
    } else if (new URL(request.url).pathname === '/icones/icone-192.png') {
        event.respondWith(fetch(request).catch(() => caches.match('/icones/icone-192.png')));
    }
});
