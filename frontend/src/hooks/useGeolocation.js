import { useCallback, useState } from 'react'

const MESSAGES = {
  1: 'Location permission was denied. Tap the map to place the pin instead.',
  2: 'Your location is unavailable right now. Tap the map to place the pin instead.',
  3: 'Finding your location took too long. Tap the map to place the pin instead.',
}

/**
 * Browser geolocation, requested only when the user asks for it.
 */
export function useGeolocation() {
  const [state, setState] = useState({ status: 'idle', error: null, position: null })

  const locate = useCallback((onSuccess) => {
    if (!('geolocation' in navigator)) {
      setState({ status: 'error', error: 'This device does not support location. Tap the map to place the pin.', position: null })
      return
    }

    setState((previous) => ({ ...previous, status: 'locating', error: null }))
    navigator.geolocation.getCurrentPosition(
      (position) => {
        const fix = {
          lat: Number(position.coords.latitude.toFixed(7)),
          lng: Number(position.coords.longitude.toFixed(7)),
          accuracy: Math.round(position.coords.accuracy),
        }
        setState({ status: 'success', error: null, position: fix })
        onSuccess?.(fix)
      },
      (error) => setState({ status: 'error', error: MESSAGES[error.code] ?? MESSAGES[2], position: null }),
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 },
    )
  }, [])

  return { ...state, locate }
}
