import L from 'leaflet'
import { useEffect, useRef } from 'react'
import { useMap } from 'react-leaflet'
import { cellIntensity } from '../../lib/heat'
import { RISK_COLORS } from '../../lib/mapColors'
import { cellCenter, describeCell, gridExtent, gridRectangles, hotspots } from '../../lib/riskGrid'
import { HeatSurface } from './HeatSurface'

const PANE = 'riskGrid'

function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}

/** A pulsing ring that marks one of the worst hotspots. */
function pulseIcon(level) {
  return L.divIcon({ className: 'risk-pulse-icon', html: `<span class="risk-pulse risk-pulse--${level}"></span>`, iconSize: [22, 22], iconAnchor: [11, 11] })
}

/**
 * The environmental risk layer, drawn below boundary outlines and markers.
 *
 * - variant "heat": a smooth glow where reports concentrate, with each
 *   cell still answering hover with its summary.
 * - variant "grid": one coloured square per ~250 m cell, as a choropleth.
 *
 * Empty cells inside the municipality boundary are tinted as low in both.
 * The worst hotspots pulse. `focus` flies the map to a cell ({ i, j }) or
 * an area ({ bounds }).
 */
export function RiskGridLayer({ grid, variant = 'heat', interactive = true, fit = false, focus = null, focusZoom = 14, focusTooltip = true, pulses = true }) {
  const map = useMap()
  const fitted = useRef(false)
  const cellLayers = useRef(new Map())

  useEffect(() => {
    if (!map.getPane(PANE)) {
      // Below the overlay pane (400), where boundary outlines are drawn.
      map.createPane(PANE).style.zIndex = '390'
    }

    const heat = variant === 'heat'
    const renderer = L.canvas({ pane: PANE, padding: 0.5 })
    const group = L.layerGroup()
    const layers = new Map()

    for (const rectangle of gridRectangles(grid)) {
      const scored = rectangle.cell !== null
      const color = RISK_COLORS[rectangle.level] ?? RISK_COLORS.low
      const base = scored
        ? heat
          ? // Invisible, but still answers hover and focus with the cell's summary.
            { color, weight: 0, opacity: 0, fillColor: color, fillOpacity: 0 }
          : { color: '#ffffff', weight: 1, opacity: 0.9, fillColor: color, fillOpacity: 0.72 }
        : { color: '#ffffff', weight: heat ? 0 : 0.5, opacity: 0.4, fillColor: RISK_COLORS.low, fillOpacity: heat ? 0.14 : 0.3 }

      const layer = L.rectangle(rectangle.bounds, { renderer, pane: PANE, ...base, interactive: interactive && scored })

      if (interactive && scored) {
        layer.bindTooltip(describeCell(rectangle.cell), { sticky: true, direction: 'top', className: 'risk-tooltip' })
        if (!heat) {
          layer.on('mouseover', () => layer.setStyle({ weight: 2.5, color: '#063d33' }))
          layer.on('mouseout', () => layer.setStyle({ weight: base.weight, color: base.color }))
        }
        layers.set(rectangle.key, layer)
      }

      group.addLayer(layer)
    }

    if (heat && grid?.cells?.length) {
      const severe = grid.levels?.find((level) => level.key === 'severe')?.min ?? 8
      const points = grid.cells.map((cell) => {
        const [lat, lng] = cellCenter(grid, cell)
        return { lat, lng, intensity: cellIntensity(cell.score, severe) }
      })
      group.addLayer(new HeatSurface(points, { pane: PANE, radiusMetres: (grid.cell_size_m ?? 250) * 1.9 }))
    }

    if (pulses) {
      for (const cell of hotspots(grid, 3)) {
        const marker = L.marker(cellCenter(grid, cell), {
          icon: pulseIcon(cell.level),
          title: describeCell(cell),
          alt: describeCell(cell),
          keyboard: interactive,
          interactive,
          zIndexOffset: 500,
        })
        if (interactive) marker.bindPopup(describeCell(cell))
        group.addLayer(marker)
      }
    }

    group.addTo(map)
    cellLayers.current = layers

    if (fit && !fitted.current) {
      const extent = gridExtent(grid)
      if (extent) {
        map.fitBounds(extent, { padding: [16, 16], maxZoom: 15, animate: false })
        fitted.current = true
      }
    }

    return () => {
      group.remove()
      // A frame later: Leaflet can lose track of a redraw it already queued
      // (for example after the instant fit above) and would then draw on a
      // removed canvas. Queued redraws run first, then the renderer goes.
      requestAnimationFrame(() => renderer.remove())
      cellLayers.current = new Map()
    }
  }, [map, grid, variant, interactive, fit, pulses])

  // Read when focusing, so a refreshed grid does not fly the map again.
  const latestGrid = useRef(grid)
  useEffect(() => {
    latestGrid.current = grid
  })

  useEffect(() => {
    const grid = latestGrid.current
    if (!focus || !grid) return

    const still = prefersReducedMotion()

    if (focus.bounds) {
      if (still) map.fitBounds(focus.bounds, { padding: [16, 16], maxZoom: focusZoom, animate: false })
      else map.flyToBounds(focus.bounds, { padding: [16, 16], maxZoom: focusZoom, duration: 1.2 })
      return
    }

    const center = cellCenter(grid, focus)
    const zoom = Math.max(map.getZoom(), focusZoom)
    const layer = cellLayers.current.get(`${focus.i}:${focus.j}`)
    const showTooltip = () => focusTooltip && layer?.openTooltip(center)

    if (still) {
      map.setView(center, zoom, { animate: false })
      showTooltip()
    } else {
      map.once('moveend', showTooltip)
      map.flyTo(center, zoom, { duration: 1.2 })
    }

    return () => map.off('moveend', showTooltip)
  }, [map, focus, focusZoom, focusTooltip])

  return null
}
