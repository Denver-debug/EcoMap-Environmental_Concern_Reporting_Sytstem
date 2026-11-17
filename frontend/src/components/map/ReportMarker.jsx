import L from 'leaflet'
import { useMemo } from 'react'
import { Marker, Popup } from 'react-leaflet'
import { markerHtml, markerKey, markerTitle } from '../../lib/markers'

const ICONS = new Map()

/** One shared icon per look, so hundreds of markers reuse a few objects. */
function iconFor(marker, colorBy) {
  const key = markerKey(marker, colorBy)
  if (!ICONS.has(key)) {
    ICONS.set(
      key,
      L.divIcon({
        className: 'report-marker-icon',
        html: markerHtml(marker, colorBy),
        iconSize: [26, 26],
        iconAnchor: [13, 13],
        popupAnchor: [0, -12],
      }),
    )
  }
  return ICONS.get(key)
}

/**
 * A report on the map: status glyph on a status- or category-coloured disc.
 * Non-interactive maps (previews) get no focus stops or popups.
 */
export function ReportMarker({ marker, colorBy = 'status', interactive = true, renderPopup, onClick }) {
  const icon = iconFor(marker, colorBy)
  const handlers = useMemo(() => (onClick ? { click: () => onClick(marker) } : undefined), [onClick, marker])

  return (
    <Marker
      position={[marker.lat, marker.lng]}
      icon={icon}
      interactive={interactive}
      keyboard={interactive}
      title={markerTitle(marker)}
      riseOnHover
      eventHandlers={interactive ? handlers : undefined}
    >
      {interactive && renderPopup && <Popup>{renderPopup(marker)}</Popup>}
    </Marker>
  )
}
