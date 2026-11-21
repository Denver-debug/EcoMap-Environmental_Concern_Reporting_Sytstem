/**
 * Push notifications on this device through the browser's Push API and the
 * service worker in public/sw.js. The server pushes a copy of every in-app
 * notification to each registered device (see PushSubscriptionController).
 *
 * iPhone and iPad only allow push for an app added to the Home Screen
 * (iOS 16.4 or later), so pushState() reports 'install' there until it is.
 */

import { api } from './api'

/** Register the service worker. Safe to call on every page load. */
export function registerServiceWorker() {
  if (!('serviceWorker' in navigator)) return
  navigator.serviceWorker.register('/sw.js').catch(() => null)
}

export function isStandalone() {
  return window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true
}

export function isIos() {
  return /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
}

function supported() {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

/** URL-safe base64 VAPID key to the bytes pushManager.subscribe() wants. */
function keyBytes(base64) {
  const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/')
  return Uint8Array.from(atob(padded), (character) => character.charCodeAt(0))
}

function sameKey(buffer, base64) {
  if (!buffer) return true
  const expected = keyBytes(base64)
  const actual = new Uint8Array(buffer)
  return actual.length === expected.length && actual.every((byte, index) => byte === expected[index])
}

async function currentSubscription() {
  const registration = await navigator.serviceWorker.getRegistration()
  return registration ? registration.pushManager.getSubscription() : null
}

/**
 * Where this device stands: 'unsupported', 'install' (iOS outside the Home
 * Screen app), 'off' (server has push turned off), 'denied', 'subscribed',
 * or 'available'.
 */
export async function pushState() {
  if (!supported()) return isIos() && !isStandalone() ? 'install' : 'unsupported'

  const { data } = await api.get('/push-subscriptions/key')
  if (!data.enabled) return 'off'
  if (Notification.permission === 'denied') return 'denied'

  const subscription = await currentSubscription()
  if (!subscription) return 'available'

  // The browser keeps its subscription even when the server lost the record
  // (database reset, deleted as expired, keys replaced), which would show
  // "On" while nothing arrives. Re-register it so "On" means reachable.
  if (Notification.permission !== 'granted' || !sameKey(subscription.options?.applicationServerKey, data.public_key)) return 'available'
  await register(subscription)
  return 'subscribed'
}

async function register(subscription) {
  const json = subscription.toJSON()
  const encodings = window.PushManager.supportedContentEncodings ?? ['aes128gcm']
  await api.post('/push-subscriptions', {
    endpoint: json.endpoint,
    keys: json.keys,
    content_encoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
  })
}

export const pushStateQuery = { queryKey: ['push-state'], queryFn: pushState, staleTime: Infinity, retry: false }

/** Ask for permission, subscribe, and register the subscription. */
export async function enablePush() {
  const permission = await Notification.requestPermission()
  if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'available'

  const { data } = await api.get('/push-subscriptions/key')
  const registration = await navigator.serviceWorker.ready
  let subscription = await registration.pushManager.getSubscription()

  // A subscription made with other keys (the server's were replaced) cannot receive pushes.
  if (subscription && !sameKey(subscription.options?.applicationServerKey, data.public_key)) {
    await subscription.unsubscribe()
    subscription = null
  }

  subscription ??= await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(data.public_key) })
  await register(subscription)

  return 'subscribed'
}

/**
 * Stop push on this device. With `quiet`, never throws: used while signing
 * out, when the next person on this device must not get these.
 */
export async function disablePush({ quiet = false } = {}) {
  try {
    if (!supported()) return 'unsupported'
    const subscription = await currentSubscription()
    if (!subscription) return 'available'

    await api.delete('/push-subscriptions', { body: { endpoint: subscription.endpoint } }).catch((error) => {
      if (!quiet) throw error
    })
    await subscription.unsubscribe()
    return 'available'
  } catch (error) {
    if (quiet) return 'available'
    throw error
  }
}
