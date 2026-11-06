import L from 'leaflet'
import { heatPalette, metresToPixels } from '../../lib/heat'

const PALETTE = heatPalette()

/** A soft round stamp: opaque in the middle, fading to nothing at the edge. */
function makeBrush(radius) {
  const brush = document.createElement('canvas')
  brush.width = brush.height = radius * 2
  const context = brush.getContext('2d')
  const gradient = context.createRadialGradient(radius, radius, 0, radius, radius, radius)
  gradient.addColorStop(0, 'rgba(0, 0, 0, 1)')
  gradient.addColorStop(0.4, 'rgba(0, 0, 0, 0.75)')
  gradient.addColorStop(1, 'rgba(0, 0, 0, 0)')
  context.fillStyle = gradient
  context.fillRect(0, 0, radius * 2, radius * 2)
  return brush
}

/**
 * A smooth heat surface over the map, drawn on one canvas: every point
 * stamps a soft circle whose strength is its intensity (0 to 1), and the
 * combined strength is recoloured green to red. The stamp's radius is set
 * in metres, so hotspots keep their size on the ground at every zoom. The
 * same technique as Leaflet.heat, without the dependency.
 *
 * points: [{ lat, lng, intensity }]
 */
export const HeatSurface = L.Layer.extend({
  options: {
    pane: 'overlayPane',
    radiusMetres: 400,
    minRadius: 16,
    maxRadius: 140,
    opacity: 0.85,
  },

  initialize(points, options) {
    this._points = points ?? []
    L.setOptions(this, options)
  },

  setPoints(points) {
    this._points = points ?? []
    if (this._map) this._draw()
    return this
  },

  onAdd(map) {
    // Hidden while Leaflet animates a zoom, then redrawn at the new scale.
    this._canvas = L.DomUtil.create('canvas', 'risk-heat leaflet-zoom-hide')
    this._canvas.setAttribute('aria-hidden', 'true')
    this._canvas.style.opacity = String(this.options.opacity)
    this.getPane().appendChild(this._canvas)
    map.on('moveend zoomend resize viewreset', this._reset, this)
    this._reset()
  },

  onRemove(map) {
    map.off('moveend zoomend resize viewreset', this._reset, this)
    this._canvas.remove()
    this._canvas = null
  },

  _reset() {
    const size = this._map.getSize()
    this._canvas.width = size.x
    this._canvas.height = size.y
    L.DomUtil.setPosition(this._canvas, this._map.containerPointToLayerPoint([0, 0]))
    this._draw()
  },

  _brushFor(radius) {
    if (this._brushRadius !== radius) {
      this._brush = makeBrush(radius)
      this._brushRadius = radius
    }
    return this._brush
  },

  _draw() {
    const map = this._map
    const canvas = this._canvas
    if (!canvas || !canvas.width || !canvas.height) return

    const context = canvas.getContext('2d', { willReadFrequently: true })
    context.clearRect(0, 0, canvas.width, canvas.height)
    if (!this._points.length) return

    const { radiusMetres, minRadius, maxRadius } = this.options
    const scale = metresToPixels(radiusMetres, map.getCenter().lat, map.getZoom())
    const radius = Math.round(Math.min(maxRadius, Math.max(minRadius, scale)))
    const brush = this._brushFor(radius)

    for (const point of this._points) {
      const { x, y } = map.latLngToContainerPoint([point.lat, point.lng])
      if (x < -radius || y < -radius || x > canvas.width + radius || y > canvas.height + radius) continue
      context.globalAlpha = Math.max(0.08, Math.min(1, point.intensity))
      context.drawImage(brush, x - radius, y - radius)
    }
    context.globalAlpha = 1

    // Recolour: the stamps' combined opacity picks the colour from the ramp.
    const image = context.getImageData(0, 0, canvas.width, canvas.height)
    const pixels = image.data
    for (let index = 3; index < pixels.length; index += 4) {
      const strength = pixels[index]
      if (!strength) continue
      const entry = strength * 4
      pixels[index - 3] = PALETTE[entry]
      pixels[index - 2] = PALETTE[entry + 1]
      pixels[index - 1] = PALETTE[entry + 2]
      pixels[index] = PALETTE[entry + 3]
    }
    context.putImageData(image, 0, 0)
  },
})
