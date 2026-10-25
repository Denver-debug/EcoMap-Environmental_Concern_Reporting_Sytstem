import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react'
import { geolocationBlocker, geolocationMessage, toFix } from './useGeolocation'

const WATCH_OPTIONS = { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 }
const ERROR_STATUS = { 1: 'denied', 2: 'unavailable', 3: 'timeout' }
const FALLBACK = 'You can still choose a start point on the map or use an external map app.'
const IDLE = { status: 'idle', fix: null, error: null }

function subscribeVisibility(callback) {
  document.addEventListener('visibilitychange', callback)
  return () => document.removeEventListener('visibilitychange', callback)
}

const isHidden = () => document.visibilityState === 'hidden'

/**
 * Continuous device location for live navigation, only while `active`.
 * The watch stops when navigation stops, when the component unmounts, and
 * while the tab is in the background; nothing is tracked unseen.
 *
 * status: idle, locating, active, paused (tab hidden), denied, unavailable,
 * timeout, insecure, or unsupported. `fix` keeps the last known position.
 */
export function useWatchPosition(active, { onFix } = {}) {
  const [watch, setWatch] = useState(IDLE)
  const hidden = useSyncExternalStore(subscribeVisibility, isHidden, () => false)
  const blocked = geolocationBlocker()
  const onFixRef = useRef(onFix)

  useEffect(() => {
    onFixRef.current = onFix
  })

  useEffect(() => {
    if (!active || hidden || blocked) return undefined

    const id = navigator.geolocation.watchPosition(
      (position) => {
        const fix = toFix(position)
        setWatch({ status: 'active', fix, error: null })
        onFixRef.current?.(fix)
      },
      (error) => {
        const status = ERROR_STATUS[error.code] ?? 'unavailable'
        setWatch((previous) => ({ ...previous, status, error: geolocationMessage(status, FALLBACK) }))
      },
      WATCH_OPTIONS,
    )

    return () => navigator.geolocation.clearWatch(id)
  }, [active, hidden, blocked])

  /** Forget an earlier error before starting again. */
  const reset = useCallback(() => setWatch((previous) => ({ ...IDLE, fix: previous.fix })), [])

  let status = watch.status
  let error = watch.error
  if (!active) {
    status = 'idle'
    error = null
  } else if (blocked) {
    status = blocked
    error = geolocationMessage(blocked, FALLBACK)
  } else if (hidden) {
    status = 'paused'
  } else if (status === 'idle') {
    status = 'locating'
  }

  return { status, fix: watch.fix, error, hidden, reset }
}
