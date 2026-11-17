/**
 * "Continue with Google" through Firebase Authentication.
 *
 * 1. Firebase opens Google's account chooser in a popup.
 * 2. The Firebase ID token goes to POST /auth/google, which signs in,
 *    confirms, or links on the server (the Laravel session cookie).
 * 3. The API answers with a path, the same places the old redirect flow
 *    used (/welcome, /two-factor-challenge, ?confirmed=1, ?error=...), and
 *    the browser opens it, so every screen handles the outcome as before.
 *
 * Firebase is loaded only when someone presses a Google button, and keeps
 * nothing after the token is read: the Laravel session is the only sign-in.
 */

import { api } from './api'

/** The person closed or replaced the popup: not an error. */
const CANCELLED = new Set(['auth/popup-closed-by-user', 'auth/cancelled-popup-request', 'auth/user-cancelled'])

/** A failure before the API was reached; `code` is a key in authMessages. */
export class GoogleSignInError extends Error {
  constructor(code) {
    super(code)
    this.name = 'GoogleSignInError'
    this.code = code
  }
}

let firebaseAuth = null

async function auth(config) {
  if (firebaseAuth) return firebaseAuth

  const [{ initializeApp }, { initializeAuth, inMemoryPersistence, browserPopupRedirectResolver }] = await Promise.all([
    import('firebase/app'),
    import('firebase/auth'),
  ])
  const app = initializeApp({ apiKey: config.api_key, authDomain: config.auth_domain, projectId: config.project_id })
  firebaseAuth = initializeAuth(app, { persistence: inMemoryPersistence, popupRedirectResolver: browserPopupRedirectResolver })

  return firebaseAuth
}

async function googleIdToken(config) {
  const firebase = await auth(config)
  const { GoogleAuthProvider, signInWithPopup, signOut } = await import('firebase/auth')
  const provider = new GoogleAuthProvider()
  provider.setCustomParameters({ prompt: 'select_account' })

  const result = await signInWithPopup(firebase, provider)
  try {
    return await result.user.getIdToken()
  } finally {
    signOut(firebase).catch(() => {})
  }
}

/**
 * Sign in (no intent), confirm it is you (intent: 'confirm'), or link
 * Google to the signed-in account (intent: 'link'). `config` is
 * settings.auth.firebase.
 *
 * Resolves false when the person closed the popup; otherwise the browser
 * leaves the page. Throws GoogleSignInError (popup blocked, Google
 * unreachable) or ApiError.
 */
export async function continueWithGoogle(config, { intent, redirect, remember } = {}) {
  if (!config) throw new GoogleSignInError('google_unavailable')

  let idToken
  try {
    idToken = await googleIdToken(config)
  } catch (caught) {
    if (CANCELLED.has(caught?.code)) return false
    throw new GoogleSignInError(caught?.code === 'auth/popup-blocked' ? 'google_popup_blocked' : 'google_failed')
  }

  const response = await api.post('/auth/google', { id_token: idToken, intent, redirect, remember: Boolean(remember) })
  window.location.assign(response.redirect)
  return true
}
