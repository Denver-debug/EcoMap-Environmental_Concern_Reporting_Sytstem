import { useEffect, useRef, useState } from 'react'
import { useSettings } from '../../hooks/useSettings'

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'

let scriptPromise = null

/** Loads Cloudflare's script once, only on pages that show the check. */
function loadTurnstile() {
  if (window.turnstile) return Promise.resolve(window.turnstile)
  if (!scriptPromise) {
    scriptPromise = new Promise((resolve, reject) => {
      const script = document.createElement('script')
      script.src = SCRIPT_SRC
      script.async = true
      script.onload = () => resolve(window.turnstile)
      script.onerror = () => {
        scriptPromise = null
        reject(new Error('The check could not load.'))
      }
      document.head.appendChild(script)
    })
  }
  return scriptPromise
}

/**
 * Cloudflare Turnstile's "are you human" check. Renders nothing while the
 * server has no site key. `onToken` receives a token, or '' when it
 * expires; a token works once, so change `resetKey` after each submit.
 */
export function TurnstileWidget({ onToken, resetKey = 0, className }) {
  const { auth } = useSettings()
  const siteKey = auth?.captcha
  const container = useRef(null)
  const widget = useRef(null)
  const callback = useRef(onToken)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    callback.current = onToken
  })

  useEffect(() => {
    if (!siteKey || !container.current) return undefined
    let cancelled = false

    loadTurnstile()
      .then((turnstile) => {
        if (cancelled || !container.current) return
        widget.current = turnstile.render(container.current, {
          sitekey: siteKey,
          theme: 'auto',
          size: 'flexible',
          callback: (token) => callback.current?.(token),
          'expired-callback': () => callback.current?.(''),
          'error-callback': () => callback.current?.(''),
        })
      })
      .catch(() => setFailed(true))

    return () => {
      cancelled = true
      if (widget.current && window.turnstile) window.turnstile.remove(widget.current)
      widget.current = null
    }
  }, [siteKey])

  useEffect(() => {
    if (!resetKey || !widget.current || !window.turnstile) return
    window.turnstile.reset(widget.current)
    callback.current?.('')
  }, [resetKey])

  if (!siteKey) return null

  return (
    <div className={className}>
      <div ref={container} />
      {failed && <p className="mt-1.5 text-xs text-danger-700">The check that you are human could not load. Check your connection and reload the page.</p>}
    </div>
  )
}
