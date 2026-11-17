import clsx from 'clsx'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useSettings } from '../../hooks/useSettings'
import { authErrorMessage } from '../../lib/authMessages'
import { continueWithGoogle, GoogleSignInError } from '../../lib/googleSignIn'
import { isLocalPath } from '../../lib/routes'

export function GoogleMark({ className }) {
  return (
    <svg viewBox="0 0 48 48" aria-hidden="true" className={className}>
      <path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.6-.4-3.9z" />
      <path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z" />
      <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z" />
      <path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z" />
    </svg>
  )
}

const BUTTON = 'flex min-h-11 w-full items-center justify-center gap-3 rounded-xl border border-line-strong bg-surface px-4 text-sm font-semibold text-ink'

function Divider() {
  return (
    <p className="mb-4 flex items-center gap-3 text-xs font-medium text-faint" aria-hidden="true">
      <span className="h-px flex-1 bg-line" />
      or
      <span className="h-px flex-1 bg-line" />
    </p>
  )
}

/**
 * An "or" divider, then "Continue with Google", for the foot of a form.
 * Google's account chooser opens in a popup (Firebase Authentication); the
 * API then signs the user in and the browser moves on. Until the server
 * has a Firebase project it is hidden; in development it shows, switched
 * off, with what to configure. `remember` carries the sign-in form's "Keep
 * me signed in" choice.
 */
export function GoogleButton({ label = 'Continue with Google', className, remember = false }) {
  const { auth } = useSettings()
  const [searchParams] = useSearchParams()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  if (!auth?.google) {
    if (!import.meta.env.DEV) return null

    return (
      <div className={className}>
        <Divider />
        <button type="button" disabled aria-describedby="google-setup" className={clsx(BUTTON, 'cursor-not-allowed opacity-60')}>
          <GoogleMark className="size-5" />
          {label}
        </button>
        <p id="google-setup" className="mt-1.5 text-xs leading-5 text-muted">
          Development: Google sign-in is not set up yet. Add <code className="font-mono">FIREBASE_API_KEY</code> and{' '}
          <code className="font-mono">FIREBASE_PROJECT_ID</code> to <code className="font-mono">backend/.env</code>, then restart the API.
        </p>
      </div>
    )
  }

  async function signIn() {
    const redirect = searchParams.get('redirect')
    setBusy(true)
    setError(null)
    try {
      const left = await continueWithGoogle(auth.firebase, { redirect: isLocalPath(redirect) ? redirect : undefined, remember })
      if (!left) setBusy(false)
    } catch (caught) {
      setError(caught instanceof GoogleSignInError ? authErrorMessage(caught.code) : caught.message)
      setBusy(false)
    }
  }

  return (
    <div className={className}>
      <Divider />
      <button
        type="button"
        onClick={signIn}
        disabled={busy}
        aria-busy={busy}
        aria-describedby={error ? 'google-error' : undefined}
        className={clsx(
          BUTTON,
          'transition-[transform,border-color,box-shadow] duration-200 hover:-translate-y-px hover:border-brand-300 hover:shadow-sm focus-visible:ring-3 focus-visible:ring-brand-300 focus-visible:outline-none disabled:cursor-wait disabled:opacity-70 disabled:hover:translate-y-0',
        )}
      >
        <GoogleMark className="size-5" />
        {label}
      </button>
      {error && (
        <p id="google-error" role="alert" className="mt-1.5 text-xs leading-5 text-danger-700">
          {error}
        </p>
      )}
    </div>
  )
}
