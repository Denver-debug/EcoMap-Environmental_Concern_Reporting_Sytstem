import { Filter, FilterX } from 'lucide-react'
import { useEffect, useRef } from 'react'
import { CircleMarker, GeoJSON, Popup, Tooltip, useMap } from 'react-leaflet'
import { shadeColor } from '../../lib/analyticsMap'
import { formatNumber, formatPercent, pluralize } from '../../lib/format'
import { MAP_COLORS } from '../../lib/mapColors'

const SELECTED = '#063d33'
// Outline for barangay circles: visible on light map imagery and around the palest shade.
const CIRCLE_EDGE = '#7c2d12'

function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}

/**
 * Moves the map when `focus` changes: { lat, lng, zoom } or { bounds }.
 * `getInset` returns the pixels the analytics panel covers ({ left,
 * bottom }), so the target lands in the visible part of the map.
 */
export function MapFocus({ focus, getInset }) {
  const map = useMap()
  const latestInset = useRef(getInset)

  useEffect(() => {
    latestInset.current = getInset
  })

  useEffect(() => {
    if (!focus) return

    const { left = 0, bottom = 0 } = latestInset.current?.() ?? {}
    const still = prefersReducedMotion()

    if (focus.bounds) {
      const options = { paddingTopLeft: [left + 40, 40], paddingBottomRight: [40, bottom + 40], maxZoom: focus.zoom ?? 16 }
      if (still) map.fitBounds(focus.bounds, { ...options, animate: false })
      else map.flyToBounds(focus.bounds, { ...options, duration: 0.9 })
      return
    }

    const zoom = Math.max(map.getZoom(), focus.zoom ?? 16)
    // Shift the centre so the point sits in the middle of the uncovered area.
    const center = map.unproject(map.project([focus.lat, focus.lng], zoom).add([-left / 2, bottom / 2]), zoom)
    if (still) map.setView(center, zoom, { animate: false })
    else map.flyTo(center, zoom, { duration: 0.9 })
  }, [map, focus])

  return null
}

function BarangayPopup({ place, total, filtered, onFilter }) {
  const map = useMap()
  const share = total > 0 ? formatPercent((place.count / total) * 100) : null
  const resolvedShare = place.count > 0 ? formatPercent((place.resolved / place.count) * 100) : null

  return (
    <div className="w-52 space-y-1.5 text-ink">
      <p className="font-semibold">Brgy. {place.name}</p>
      <p className="text-sm">
        <span className="tabular font-semibold">{pluralize(place.count, 'report')}</span>
        {share && place.count > 0 && <span className="text-muted"> · {share} of the period</span>}
      </p>
      <p className="text-xs text-muted">
        {formatNumber(place.resolved)} resolved{resolvedShare ? ` (${resolvedShare})` : ''}
      </p>
      {place.approximate && <p className="text-[11px] text-faint">Placed at the average position of its reports; no boundary or centre is configured.</p>}
      <button
        type="button"
        onClick={() => {
          map.closePopup()
          onFilter(filtered ? '' : String(place.id))
        }}
        className="inline-flex min-h-8 items-center gap-1.5 rounded-lg text-sm font-semibold text-brand-700 hover:text-brand-800"
      >
        {filtered ? <FilterX aria-hidden="true" className="size-4" /> : <Filter aria-hidden="true" className="size-4" />}
        {filtered ? 'Show all barangays' : 'Analyse this barangay only'}
      </button>
    </div>
  )
}

/**
 * Barangays shaded by reports in the period: boundaries as a choropleth,
 * barangays without a boundary as circles sized by their count. Selecting
 * one opens its figures and can narrow the whole page to it.
 */
export function BarangayLayer({ places, max, total, selectedId, onFilter }) {
  const polygons = places.filter((place) => place.boundary)
  // Biggest circles first, so smaller ones stay on top and clickable.
  const circles = places.filter((place) => !place.boundary && place.point).sort((a, b) => b.count - a.count)

  const popup = (place, selected) => (
    <Popup>
      <BarangayPopup place={place} total={total} filtered={selected} onFilter={onFilter} />
    </Popup>
  )
  const tooltip = (place) => (
    <Tooltip sticky direction="top">
      Brgy. {place.name} · {pluralize(place.count, 'report')}
    </Tooltip>
  )

  return (
    <>
      {polygons.map((place) => {
        const selected = String(place.id) === String(selectedId)
        const fill = shadeColor(place.count, max)
        const style = {
          color: selected ? SELECTED : MAP_COLORS.barangay,
          weight: selected ? 3 : 1.25,
          opacity: 0.9,
          fillColor: fill ?? '#ffffff',
          fillOpacity: fill ? 0.55 : 0.05,
        }

        return (
          <GeoJSON
            key={`${place.id}-${fill}-${selected}`}
            data={place.boundary}
            style={style}
            eventHandlers={{
              mouseover: (event) => event.layer?.setStyle?.({ weight: selected ? 3.5 : 2.5, fillOpacity: fill ? 0.7 : 0.12 }),
              mouseout: (event) => event.layer?.setStyle?.(style),
            }}
          >
            {tooltip(place)}
            {popup(place, selected)}
          </GeoJSON>
        )
      })}

      {circles.map((place) => {
        const selected = String(place.id) === String(selectedId)
        const fill = shadeColor(place.count, max)

        return (
          <CircleMarker
            key={`${place.id}-${fill}-${selected}`}
            center={[place.point.lat, place.point.lng]}
            radius={place.count > 0 && max > 0 ? 8 + 20 * Math.sqrt(place.count / max) : 5}
            pathOptions={{
              color: selected ? SELECTED : CIRCLE_EDGE,
              weight: selected ? 3 : 1.25,
              opacity: 0.85,
              fillColor: fill ?? '#9aa8a2',
              fillOpacity: fill ? 0.85 : 0.6,
            }}
          >
            {tooltip(place)}
            {popup(place, selected)}
          </CircleMarker>
        )
      })}
    </>
  )
}

/** Dashed rings around locations with repeated verified reports. */
export function RecurringLocations({ hotspots }) {
  return hotspots.map((spot) => (
    <CircleMarker
      key={`${spot.lat}-${spot.lng}`}
      center={[spot.lat, spot.lng]}
      radius={10 + Math.min(18, spot.count * 2)}
      pathOptions={{ color: MAP_COLORS.hotspot, weight: 1.5, fillColor: MAP_COLORS.hotspot, fillOpacity: 0.12, dashArray: '4 4' }}
    >
      <Tooltip>
        {pluralize(spot.count, 'verified report')} · {spot.top_category ?? 'Mixed'}
        {spot.barangay ? ` · Brgy. ${spot.barangay}` : ''}
      </Tooltip>
    </CircleMarker>
  ))
}
