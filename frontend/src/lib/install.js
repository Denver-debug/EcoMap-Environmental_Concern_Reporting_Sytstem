/**
 * "Install EcoMap" on Android and desktop Chrome or Edge. The browser offers
 * installation once through `beforeinstallprompt`; it is kept here so a
 * button can show the prompt later. Safari (iPhone, iPad, Mac) has no such
 * event: people use Share > Add to Home Screen instead.
 */

let deferredPrompt = null
const listeners = new Set()

function notify() {
  listeners.forEach((listener) => listener())
}

if (typeof window !== 'undefined') {
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    deferredPrompt = event
    notify()
  })
  window.addEventListener('appinstalled', () => {
    deferredPrompt = null
    notify()
  })
}

export function canPromptInstall() {
  return deferredPrompt !== null
}

/** Show the browser's install dialog. Resolves true when accepted. */
export async function promptInstall() {
  if (!deferredPrompt) return false
  const prompt = deferredPrompt
  deferredPrompt = null
  notify()
  await prompt.prompt()
  const { outcome } = await prompt.userChoice
  return outcome === 'accepted'
}

/** For useSyncExternalStore. */
export function subscribeInstall(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}
