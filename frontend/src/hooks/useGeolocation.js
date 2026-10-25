import { useCallback, useState } from 'react'

const FIX_OPTIONS = { enableHighAccuracy: true, timeout: 15000, maximumAge: 10000 }
const ERROR_STATUS = { 1: 'denied', 2: 'unavailable', 3: 'timeout' }

/**
 * Why location cannot be requested at all: browsers only offer it on
 * HTTPS pages (and on localhost during development).
 */
export function geolocationBlocker() {
  if (typeof window !== 'undefined' && window.isSecureContext === false) return 'insecure'
  if (typeof navigator === 'undefined' || !('geolocation' in navigator)) return 'unsupported'
  return null
}

/** A readable explanation for each failure, ending with what to do instead. */
export function geolocationMessage(status, fallback = 'Tap the map to place the pin instead.') {
  return {
    denied: `Location permission was denied. Allow location for this site in your browser settings, or ${fallback.charAt(0).toLowerCase()}${fallback.slice(1)}`,
    unavailable: `Your device could not find its location (no GPS or network signal). ${fallback}`,
    timeout: `Finding your location took too long. Try again with a clearer view of the sky. ${fallback}`,
    insecure: `Location is only available on a secure (HTTPS) connection. ${fallback}`,
    unsupported: `This browser does not support location. ${fallback}`,
  }[status] ?? null
}

export function toFix(position) {
  return {
    lat: Number(position.coords.latitude.toFixed(7)),
    lng: Number(position.coords.longitude.toFixed(7)),
    accuracy: Math.round(position.coords.accuracy),
    at: position.timestamp,
  }
}

/**
 * One-off browser geolocation, requested only when the user asks for it.
 * Status: idle, locating, success, denied, unavailable, timeout,
 * insecure, or unsupported.
 */
export function useGeolocation({ fallback } = {}) {
  const [state, setState] = useState({ status: 'idle', error: null, position: null })

  const locate = useCallback(
    (onSuccess) => {
      const blocked = geolocationBlocker()
      if (blocked) {
        setState({ status: blocked, error: geolocationMessage(blocked, fallback), position: null })
        return
      }

      setState((previous) => ({ ...previous, status: 'locating', error: null }))
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const fix = toFix(position)
          setState({ status: 'success', error: null, position: fix })
          onSuccess?.(fix)
        },
        (error) => {
          const status = ERROR_STATUS[error.code] ?? 'unavailable'
          setState({ status, error: geolocationMessage(status, fallback), position: null })
        },
        FIX_OPTIONS,
      )
    },
    [fallback],
  )

  return { ...state, locate }
}
