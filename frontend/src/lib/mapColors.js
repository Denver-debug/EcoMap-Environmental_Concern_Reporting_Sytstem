/**
 * Leaflet draws vectors on a canvas, which cannot read CSS variables, so
 * map colours are read from the active theme when a layer renders.
 */
export function cssColor(token, fallback) {
  if (typeof window === 'undefined') return fallback
  const value = getComputedStyle(document.documentElement).getPropertyValue(`--color-${token}`).trim()
  return value || fallback
}

export const DEVICE_COLOR_FALLBACK = '#1570b3'
