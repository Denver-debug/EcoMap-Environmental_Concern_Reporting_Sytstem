/**
 * Colour and scale for the smooth risk heat surface. Pure functions, so
 * they run under `node --test`; the Leaflet layer lives in
 * components/map/HeatSurface.js.
 */

/**
 * Green to deep red, from transparent at zero. Positions are intensities
 * (0 to 1); RGBA channels are 0 to 255. The middle stops line up with the
 * level colours used in legends and tooltips.
 */
const STOPS = [
  [0, [26, 152, 80, 0]],
  [0.12, [26, 152, 80, 150]],
  [0.3, [145, 207, 96, 185]],
  [0.48, [254, 224, 139, 205]],
  [0.66, [252, 141, 89, 220]],
  [0.84, [215, 48, 39, 232]],
  [1, [165, 0, 38, 242]],
]

/**
 * 256 RGBA entries: entry n is the colour for intensity n / 255. Built once
 * and used to recolour the heat canvas pixel by pixel.
 */
export function heatPalette() {
  const palette = new Uint8ClampedArray(256 * 4)

  for (let index = 0; index < 256; index += 1) {
    const position = index / 255
    const upper = STOPS.findIndex(([stop]) => stop >= position)
    const [toStop, to] = STOPS[Math.max(upper, 0)]
    const [fromStop, from] = STOPS[Math.max(upper - 1, 0)]
    const mix = toStop === fromStop ? 1 : (position - fromStop) / (toStop - fromStop)

    for (let channel = 0; channel < 4; channel += 1) {
      palette[index * 4 + channel] = Math.round(from[channel] + (to[channel] - from[channel]) * mix)
    }
  }

  return palette
}

/** The same ramp as a CSS gradient, for legends. */
export const HEAT_GRADIENT = `linear-gradient(to right, ${STOPS.slice(1)
  .map(([stop, [red, green, blue]]) => `rgb(${red} ${green} ${blue}) ${Math.round(((stop - 0.12) / 0.88) * 100)}%`)
  .join(', ')})`

/** How hot a cell glows: its score as a share of the "severe" threshold. */
export function cellIntensity(score, severeMin = 8) {
  if (!(severeMin > 0)) return 0
  return Math.max(0, Math.min(1, score / severeMin))
}

/** Length on screen of a distance on the ground, in Web Mercator at a zoom level. */
export function metresToPixels(metres, latitude, zoom) {
  const metresPerPixel = (40_075_016.686 * Math.cos((latitude * Math.PI) / 180)) / 2 ** (zoom + 8)
  return metres / metresPerPixel
}
