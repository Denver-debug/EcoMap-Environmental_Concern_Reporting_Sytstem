import 'leaflet/dist/leaflet.css'
import L from 'leaflet'
import { useEffect, useMemo } from 'react'
import { CircleMarker, GeoJSON, MapContainer, Popup, TileLayer, useMap } from 'react-leaflet'
import { markerColor } from '../../lib/status'

const FALLBACK_CENTER = [12.88, 121.77]

function ResizeWatcher() {
  const map = useMap()

  useEffect(() => {
    const observer = new ResizeObserver(() => map.invalidateSize())
    observer.observe(map.getContainer())
    return () => observer.disconnect()
  }, [map])

  return null
}

function FitToMarkers({ markers, enabled }) {
  const map = useMap()

  useEffect(() => {
    if (!enabled || markers.length < 2) return
    const bounds = L.latLngBounds(markers.map((marker) => [marker.lat, marker.lng]))
    if (bounds.isValid()) map.fitBounds(bounds.pad(0.15), { maxZoom: 15 })
  }, [map, markers, enabled])

  return null
}

function Recenter({ center, zoom }) {
  const map = useMap()

  useEffect(() => {
    if (center) map.setView(center, zoom ?? map.getZoom())
  }, [map, center, zoom])

  return null
}

const BOUNDARY_STYLE = { color: '#063d33', weight: 2, dashArray: '6 6', fillColor: '#10a56f', fillOpacity: 0.05 }
const BARANGAY_STYLE = { color: '#10a56f', weight: 1, dashArray: '3 5', fillOpacity: 0 }

/**
 * Municipality map. Everything shown comes from the API's geographic
 * configuration; nothing is hard-coded for a particular municipality.
 */
export function MunicipalityMap({
  config,
  markers = [],
  renderPopup,
  onMarkerClick,
  interactive = true,
  fitToMarkers = false,
  className = 'h-80',
  label,
  focus,
  children,
}) {
  // Keyed on the coordinates, not the arrays, so refreshed markers do not
  // re-center the map (and reload tiles) after the user has panned.
  const centerLat = focus?.lat ?? config?.center?.lat ?? markers[0]?.lat
  const centerLng = focus?.lng ?? config?.center?.lng ?? markers[0]?.lng
  const center = useMemo(
    () => (centerLat != null && centerLng != null ? [centerLat, centerLng] : FALLBACK_CENTER),
    [centerLat, centerLng],
  )

  const zoom = focus ? 15 : config?.center ? (config.default_zoom ?? 13) : markers.length ? 13 : 6
  const boundaryKey = useMemo(() => (config?.boundary ? JSON.stringify(config.boundary).length : 0), [config])

  return (
    <div className={`relative isolate overflow-hidden rounded-xl bg-[#e8efe9] ring-1 ring-line ${className}`}>
      <MapContainer
        center={center}
        zoom={zoom}
        // One canvas instead of an SVG element per marker; up to 1000 markers.
        preferCanvas
        scrollWheelZoom={false}
        dragging={interactive}
        touchZoom={interactive}
        doubleClickZoom={interactive}
        zoomControl={interactive}
        keyboard={interactive}
        attributionControl
        className="size-full"
      >
        <TileLayer
          attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
          url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
          maxZoom={19}
        />
        <ResizeWatcher />
        <Recenter center={center} zoom={zoom} />
        <FitToMarkers markers={markers} enabled={fitToMarkers} />

        {config?.boundary && <GeoJSON key={`boundary-${boundaryKey}`} data={config.boundary} style={BOUNDARY_STYLE} interactive={false} />}
        {config?.barangays
          ?.filter((barangay) => barangay.boundary)
          .map((barangay) => (
            <GeoJSON key={`barangay-${barangay.id}`} data={barangay.boundary} style={BARANGAY_STYLE} interactive={false} />
          ))}

        {markers.map((marker, index) => (
          <CircleMarker
            key={marker.id ?? `${marker.reference}-${index}`}
            center={[marker.lat, marker.lng]}
            radius={marker.is_mine ? 9 : 7}
            pathOptions={{
              color: marker.is_mine ? '#0a2a21' : '#ffffff',
              weight: marker.is_mine ? 2.5 : 1.5,
              fillColor: markerColor(marker),
              fillOpacity: 0.92,
            }}
            eventHandlers={onMarkerClick ? { click: () => onMarkerClick(marker) } : undefined}
          >
            {renderPopup && <Popup>{renderPopup(marker)}</Popup>}
          </CircleMarker>
        ))}

        {children}
      </MapContainer>

      {label && (
        <span className="pointer-events-none absolute top-2 right-2 z-[500] max-w-[calc(100%-3.75rem)] truncate rounded-md bg-white/90 px-2 py-1 text-[11px] font-medium text-muted shadow-sm">
          {label}
        </span>
      )}
    </div>
  )
}
