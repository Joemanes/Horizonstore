// HorizonStore Service Worker — PWA Offline Support
const CACHE_NAME = 'horizonstore-v1';
const OFFLINE_URL = '/horizonstore/frontend/pages/offline.php';

const PRECACHE = [
  '/horizonstore/index.php',
  '/horizonstore/assets/css/main.css',
  '/horizonstore/assets/js/main.js',
  '/horizonstore/assets/img/logo.png',
  '/horizonstore/assets/img/no-img.png',
  OFFLINE_URL,
];

self.addEventListener('install', e => {
  e.waitUntil(
    caches.open(CACHE_NAME).then(cache => cache.addAll(PRECACHE).catch(()=>{}))
  );
  self.skipWaiting();
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(keys => Promise.all(
      keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k))
    ))
  );
  self.clients.claim();
});

self.addEventListener('fetch', e => {
  // Sèlman pou GET request HTML
  if (e.request.method !== 'GET') return;
  const url = new URL(e.request.url);

  // Cache-first pou imaj ak assets
  if (url.pathname.match(/\.(jpg|jpeg|png|webp|gif|svg|ico|css|js|woff2?)$/)) {
    e.respondWith(
      caches.match(e.request).then(cached => {
        if (cached) return cached;
        return fetch(e.request).then(res => {
          if (res.ok) {
            const clone = res.clone();
            caches.open(CACHE_NAME).then(c => c.put(e.request, clone));
          }
          return res;
        }).catch(() => new Response('', {status: 503}));
      })
    );
    return;
  }

  // Network-first pou paj HTML — si pa entènèt, montre offline.php
  if (e.request.headers.get('accept')?.includes('text/html')) {
    e.respondWith(
      fetch(e.request).catch(() =>
        caches.match(OFFLINE_URL).then(r => r || new Response('<h1>Offline</h1>', {headers:{'Content-Type':'text/html'}}))
      )
    );
  }
});

// Push notification handling
self.addEventListener('push', e => {
  const data = e.data?.json() || {};
  const title = data.title || 'HorizonStore';
  const opts  = {
    body: data.body || 'Ou gen yon nouvo notifikasyon',
    icon: '/horizonstore/assets/img/logo.png',
    badge:'/horizonstore/assets/img/badge.png',
    data: { url: data.url || '/horizonstore/' },
    vibrate: [100, 50, 100],
  };
  e.waitUntil(self.registration.showNotification(title, opts));
});

self.addEventListener('notificationclick', e => {
  e.notification.close();
  e.waitUntil(clients.openWindow(e.notification.data?.url || '/horizonstore/'));
});
