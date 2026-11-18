/*
 * EcoMap service worker: shows push notifications and opens the app when
 * one is tapped. It deliberately caches nothing, so a new release is
 * always what loads; the browser still treats the site as an installable
 * app because of manifest.webmanifest.
 *
 * Each push carries {id, kind, title, body, link} (see the backend's
 * SendPushNotification listener).
 */

self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))

function readMessage(data) {
  try {
    return data ? data.json() : {}
  } catch {
    return { title: data.text() }
  }
}

self.addEventListener('push', (event) => {
  const message = readMessage(event.data)
  const title = message.title || 'EcoMap'
  const link = new URL(message.link || '/', self.location.origin)
  // The app marks the notification read when it opens with this parameter.
  if (message.id) link.searchParams.set('notification', message.id)

  event.waitUntil(
    Promise.all([
      self.registration.showNotification(title, {
        body: message.body || undefined,
        icon: '/icons/icon-192.png',
        badge: '/icons/badge-96.png',
        tag: message.id || undefined,
        data: { link: link.pathname + link.search },
      }),
      // Open tabs refresh the bell and notification list right away.
      self.clients.matchAll({ type: 'window' }).then((clients) => clients.forEach((client) => client.postMessage({ type: 'ecomap:push' }))),
    ]),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const link = event.notification.data?.link || '/'

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
      const open = clients.find((client) => new URL(client.url).origin === self.location.origin)
      if (open) {
        open.postMessage({ type: 'ecomap:navigate', link })
        return open.focus()
      }
      return self.clients.openWindow(link)
    }),
  )
})
