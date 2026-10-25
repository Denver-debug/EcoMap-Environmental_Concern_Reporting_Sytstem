import { useCallback, useState } from 'react'

const clamp = (value, min, max) => Math.min(max, Math.max(min, value))

/**
 * The map area to load markers for, as the API's "south,west,north,east".
 *
 * Zoomed out to the whole municipality (below minZoom) there is no area
 * limit. Zoomed in, the visible area is padded by a quarter and rounded
 * outward to 0.01° (about 1 km), so small pans reuse the cached response.
 * `ready` turns true once the map has reported, so the first request
 * already carries the right area.
 */
export function useViewportBbox({ minZoom = 12 } = {}) {
  const [state, setState] = useState({ ready: false, bbox: null })

  const onViewportChange = useCallback(
    ({ bounds, zoom }) => {
      let bbox = null

      if (zoom >= minZoom) {
        const padded = bounds.pad(0.25)
        const south = clamp(Math.floor(padded.getSouth() * 100) / 100, -90, 90)
        const west = clamp(Math.floor(padded.getWest() * 100) / 100, -180, 180)
        const north = clamp(Math.ceil(padded.getNorth() * 100) / 100, -90, 90)
        const east = clamp(Math.ceil(padded.getEast() * 100) / 100, -180, 180)
        if (south < north && west < east) bbox = [south, west, north, east].map((value) => value.toFixed(2)).join(',')
      }

      setState((previous) => (previous.ready && previous.bbox === bbox ? previous : { ready: true, bbox }))
    },
    [minZoom],
  )

  return { ...state, onViewportChange }
}
