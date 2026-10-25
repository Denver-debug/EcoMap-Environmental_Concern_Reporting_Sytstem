import L from 'leaflet'
import { useMemo, useState } from 'react'
import { Marker, Popup, useMap, useMapEvents } from 'react-leaflet'
import { clusterByGrid, groupIdentical, shouldCluster } from '../../lib/cluster'
import { markerTitle } from '../../lib/markers'
import { ReportMarker } from './ReportMarker'

function bubbleIcon(count, stack) {
  const size = count < 10 ? 34 : count < 100 ? 40 : 46
  return L.divIcon({
    className: 'report-marker-icon',
    html: `<span class="map-cluster${stack ? ' map-cluster--stack' : ''}" style="--size:${size}px">${count > 999 ? '999+' : count}</span>`,
    iconSize: [size, size],
    iconAnchor: [size / 2, size / 2],
    popupAnchor: [0, -size / 2],
  })
}

/** Reports at one exact point: a list in a popup, since zooming cannot separate them. */
function StackPopup({ group, renderPopup }) {
  const shown = group.members.slice(0, 25)
  return (
    <Popup maxHeight={320}>
      <div className="w-56 space-y-3">
        <p className="text-xs font-semibold text-muted">{group.count} reports at this spot</p>
        <ul className="space-y-3 divide-y divide-line">
          {shown.map((marker, index) => (
            <li key={marker.id ?? `${marker.reference}-${index}`} className="pt-3 first:pt-0">
              {renderPopup ? renderPopup(marker) : <p className="text-sm">{markerTitle(marker)}</p>}
            </li>
          ))}
        </ul>
        {group.count > shown.length && <p className="text-xs text-muted">and {group.count - shown.length} more — use the filters to narrow the list.</p>}
      </div>
    </Popup>
  )
}

/**
 * Report markers that merge into numbered clusters when crowded. Only
 * markers near the visible area are rendered.
 */
export function ClusterLayer({ markers, colorBy, interactive = true, renderPopup, onMarkerClick, enabled = true }) {
  const map = useMap()
  const [view, setView] = useState(() => ({ zoom: map.getZoom(), bounds: map.getBounds() }))

  useMapEvents({
    moveend: () => setView({ zoom: map.getZoom(), bounds: map.getBounds() }),
  })

  const groups = useMemo(() => {
    const area = view.bounds.pad(0.25)
    const visible = markers.filter((marker) => area.contains([marker.lat, marker.lng]))

    if (!enabled || !shouldCluster(visible.length, view.zoom)) return groupIdentical(visible)

    return clusterByGrid(visible, { project: (marker) => map.project([marker.lat, marker.lng], view.zoom), cellSize: 64 })
  }, [markers, view, map, enabled])

  return groups.map((group, index) => {
    if (group.type === 'single') {
      const { marker } = group
      return (
        <ReportMarker
          key={marker.id ?? `${marker.reference}-${index}`}
          marker={marker}
          colorBy={colorBy}
          interactive={interactive}
          renderPopup={renderPopup}
          onClick={onMarkerClick}
        />
      )
    }

    const stack = group.type === 'stack'
    const key = `${group.type}-${group.members[0].id ?? group.members[0].reference}-${group.count}`
    const label = stack ? `${group.count} reports at one spot` : `${group.count} reports here, select to zoom in`

    return (
      <Marker
        key={key}
        position={[group.lat, group.lng]}
        icon={bubbleIcon(group.count, stack)}
        interactive={interactive}
        keyboard={interactive}
        title={label}
        eventHandlers={
          interactive && !stack
            ? {
                click: () => {
                  const { south, west, north, east } = group.bounds
                  map.fitBounds([[south, west], [north, east]], { padding: [48, 48], maxZoom: 18 })
                },
              }
            : undefined
        }
      >
        {interactive && stack && <StackPopup group={group} renderPopup={renderPopup} />}
      </Marker>
    )
  })
}
