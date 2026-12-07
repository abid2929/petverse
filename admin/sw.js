/* PetVerse Admin app: shows a phone notification for each new order / booking */
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", e => e.waitUntil(self.clients.claim()));
self.addEventListener("fetch", () => { });
self.addEventListener("push", e => {
  e.waitUntil((async () => {
    let d = { title: "PetVerse", body: "নতুন অর্ডার এসেছে", url: "./#orders" };
    try { const r = await fetch("api.php?a=push_last", { credentials: "include", cache: "no-store" }); if (r.ok) { const j = await r.json(); if (j && j.title) d = j } } catch (err) { }
    return self.registration.showNotification(d.title, { body: d.body, icon: "../img/icon-192.png", badge: "../img/icon-96.png", image: d.image || undefined, tag: d.tag || "pv", renotify: true, requireInteraction: true, vibrate: [200, 100, 200], data: { url: d.url || "./#orders" } });
  })());
});
self.addEventListener("notificationclick", e => {
  e.notification.close(); const url = new URL(e.notification.data && e.notification.data.url || "./#orders", self.registration.scope).href;
  e.waitUntil((async () => { const L = await self.clients.matchAll({ type: "window", includeUncontrolled: true }); for (const c of L) if (c.url.startsWith(self.registration.scope)) { await c.focus(); return c.navigate(url) } return self.clients.openWindow(url) })());
});
