import L from 'leaflet'
import { LocateFixed } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Marker, useMap, useMapEvents } from 'react-leaflet'
import { useGeolocation } from '../../hooks/useGeolocation'
import { Button } from '../ui/Button'
import { Notice } from '../ui/feedback'
import { TextField } from '../ui/inputs'
import { MunicipalityMap } from './MunicipalityMap'
import { coverageLabel } from '../../lib/map'

const PIN_ICON = L.divIcon({
  className: 'ecomap-pin',
  html: `<svg width="30" height="40" viewBox="0 0 30 40" aria-hidden="true"><path d="M15 1C7.3 1 1 7.1 1 14.7 1 25 15 39 15 39s14-14 14-24.3C29 7.1 22.7 1 15 1Z" fill="#1f7a52" stroke="#fff" stroke-width="2"/><circle cx="15" cy="14.5" r="5" fill="#fff"/></svg>`,
  iconSize: [30, 40],
  iconAnchor: [15, 39],
})

function ClickToPlace({ onPick }) {
  useMapEvents({ click: (event) => onPick(event.latlng) })
  return null
}

function FlyTo({ position }) {
  const map = useMap()

  useEffect(() => {
    if (position) map.flyTo([position.lat, position.lng], Math.max(map.getZoom(), 16), { duration: 0.6 })
  }, [map, position])

  return null
}

/**
 * Pick a report location: use the device location (only after the user
 * asks), tap the map, drag the pin, or type coordinates.
 */
export function LocationPicker({ config, value, onChange, error, label }) {
  const geolocation = useGeolocation()
  const [flyTarget, setFlyTarget] = useState(null)
  const [showManual, setShowManual] = useState(false)

  function locateDevice() {
    geolocation.locate((fix) => {
      onChange({ lat: fix.lat, lng: fix.lng }, 'gps', fix.accuracy)
      setFlyTarget(fix)
    })
  }

  const position = value?.lat !== undefined && value?.lat !== null && value?.lat !== '' ? value : null
  const markerHandlers = useMemo(
    () => ({
      dragend: (event) => {
        const { lat, lng } = event.target.getLatLng()
        onChange({ lat: Number(lat.toFixed(7)), lng: Number(lng.toFixed(7)) }, 'manual')
      },
    }),
    [onChange],
  )

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" size="sm" icon={LocateFixed} loading={geolocation.status === 'locating'} onClick={locateDevice}>
          Use my location
        </Button>
        <span className="text-xs text-muted">or tap the map to place the pin</span>
      </div>

      {geolocation.error && <Notice tone="attention">{geolocation.error}</Notice>}

      <MunicipalityMap
        config={config}
        className="h-64 sm:h-80"
        label={label ?? coverageLabel(config)}
      >
        <ClickToPlace onPick={(latlng) => onChange({ lat: Number(latlng.lat.toFixed(7)), lng: Number(latlng.lng.toFixed(7)) }, 'manual')} />
        <FlyTo position={flyTarget} />
        {position && <Marker position={[position.lat, position.lng]} icon={PIN_ICON} draggable eventHandlers={markerHandlers} />}
      </MunicipalityMap>

      <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
        <p className={error ? 'font-medium text-danger-700' : 'text-muted'} role={error ? 'alert' : undefined}>
          {error ??
            (position
              ? `Pin: ${Math.abs(position.lat).toFixed(5)}° ${position.lat >= 0 ? 'N' : 'S'}, ${Math.abs(position.lng).toFixed(5)}° ${position.lng >= 0 ? 'E' : 'W'}`
              : 'No location selected yet.')}
        </p>
        <button type="button" onClick={() => setShowManual((open) => !open)} className="min-h-9 rounded-md px-2 font-semibold text-brand-700 hover:bg-brand-50" aria-expanded={showManual}>
          {showManual ? 'Hide coordinates' : 'Enter coordinates'}
        </button>
      </div>

      {showManual && (
        <div className="grid grid-cols-2 gap-3">
          <TextField
            label="Latitude"
            inputMode="decimal"
            value={position?.lat ?? ''}
            onChange={(event) => onChange({ lat: event.target.value === '' ? '' : Number(event.target.value), lng: position?.lng ?? '' }, 'manual')}
          />
          <TextField
            label="Longitude"
            inputMode="decimal"
            value={position?.lng ?? ''}
            onChange={(event) => onChange({ lat: position?.lat ?? '', lng: event.target.value === '' ? '' : Number(event.target.value) }, 'manual')}
          />
        </div>
      )}
    </div>
  )
}
