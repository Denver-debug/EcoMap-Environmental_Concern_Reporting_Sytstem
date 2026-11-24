import L from 'leaflet'
import { Crosshair, LoaderCircle, LocateFixed, MapPin, TriangleAlert } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Circle, CircleMarker, Marker, useMap, useMapEvents } from 'react-leaflet'
import { useGeolocation } from '../../hooks/useGeolocation'
import { formatAccuracy, formatCoordinates } from '../../lib/geo'
import { coverageLabel } from '../../lib/map'
import { MAP_COLORS } from '../../lib/mapColors'
import { Button } from '../ui/Button'
import { Notice } from '../ui/feedback'
import { TextField } from '../ui/inputs'
import { MunicipalityMap } from './MunicipalityMap'

const PIN_ICON = L.divIcon({
  className: 'ecomap-pin',
  html: `<svg width="30" height="40" viewBox="0 0 30 40" aria-hidden="true"><path d="M15 1C7.3 1 1 7.1 1 14.7 1 25 15 39 15 39s14-14 14-24.3C29 7.1 22.7 1 15 1Z" fill="#05825a" stroke="#fff" stroke-width="2"/><circle cx="15" cy="14.5" r="5" fill="#fff"/></svg>`,
  iconSize: [30, 40],
  iconAnchor: [15, 39],
})

/** Accuracy worse than this is flagged so the reporter checks the pin. */
const LOW_ACCURACY_METERS = 100

const SOURCE_LABELS = {
  gps: 'Your device location',
  adjusted: 'Adjusted from your device location',
  manual: 'Placed on the map',
}

function ClickToPlace({ onPick }) {
  useMapEvents({ click: (event) => onPick(event.latlng) })
  return null
}

function FlyTo({ position }) {
  const map = useMap()

  useEffect(() => {
    if (position) map.flyTo([position.lat, position.lng], Math.max(map.getZoom(), 17), { duration: 0.6 })
  }, [map, position])

  return null
}

/** Where the device is, drawn separately from the concern pin. */
function DeviceMarker({ fix }) {
  const color = MAP_COLORS.device

  return (
    <>
      <Circle
        center={[fix.lat, fix.lng]}
        radius={fix.accuracy}
        pathOptions={{ color, weight: 1, fillColor: color, fillOpacity: 0.12 }}
        interactive={false}
      />
      <CircleMarker
        center={[fix.lat, fix.lng]}
        radius={7}
        pathOptions={{ color: '#ffffff', weight: 2.5, fillColor: color, fillOpacity: 1 }}
        interactive={false}
      />
    </>
  )
}

function GpsStatus({ geolocation, device }) {
  if (geolocation.status === 'locating') {
    return (
      <p className="flex items-center gap-2 text-sm text-muted" aria-live="polite">
        <LoaderCircle aria-hidden="true" className="size-4 animate-spin text-brand-600" />
        Finding your location… Your browser may ask for permission.
      </p>
    )
  }

  if (geolocation.error) return <Notice tone="attention">{geolocation.error}</Notice>

  if (device) {
    const low = device.accuracy > LOW_ACCURACY_METERS
    return (
      <p className={low ? 'flex items-start gap-2 text-sm font-medium text-attention-700' : 'text-sm text-muted'} aria-live="polite">
        {low && <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />}
        {low
          ? `Your location is only accurate to ${formatAccuracy(device.accuracy)}. Drag the pin to the exact spot.`
          : `Device location found (${formatAccuracy(device.accuracy)}).`}
      </p>
    )
  }

  return null
}

function AddressLine({ address }) {
  if (!address || address.status === 'off' || address.status === 'idle') return null

  if (address.status === 'loading') return <p className="text-xs text-muted">Looking up the address…</p>
  if (address.status === 'error') return <p className="text-xs text-muted">Address lookup unavailable — the coordinates will still be saved.</p>
  if (address.status === 'none') return <p className="text-xs text-muted">No street address found for this spot.</p>

  return (
    <div className="text-xs text-muted">
      <p className="text-sm text-ink-soft">
        <span className="font-medium text-ink">Near:</span> {address.label}
      </p>
      {/* Attribution is fixed server configuration, not user input. */}
      {address.attribution && <p className="mt-0.5" dangerouslySetInnerHTML={{ __html: address.attribution }} />}
    </div>
  )
}

/**
 * Pick a location: the device location (only after the user asks), a tap
 * on the map, a dragged pin, or typed coordinates.
 *
 * purpose="concern" (report form) distinguishes the reporter's device
 * location from the concern location; purpose="center" is the plain picker
 * used for a municipality's map center. `initialFix` is a device fix taken
 * before the picker mounted (the report form's location prompt).
 */
export function LocationPicker({ config, value, onChange, error, label, purpose = 'concern', source, address, initialFix = null }) {
  const forConcern = purpose === 'concern'
  const geolocation = useGeolocation()
  const [device, setDevice] = useState(initialFix)
  const [flyTarget, setFlyTarget] = useState(initialFix)
  const [showManual, setShowManual] = useState(false)

  const position = value?.lat !== undefined && value?.lat !== null && value?.lat !== '' ? value : null
  // After a device fix, any move means "the problem is over there".
  const movedSource = device ? 'adjusted' : 'manual'

  function locateDevice() {
    geolocation.locate((fix) => {
      setDevice(fix)
      onChange({ lat: fix.lat, lng: fix.lng }, 'gps', fix.accuracy)
      setFlyTarget(fix)
    })
  }

  const markerHandlers = useMemo(
    () => ({
      dragend: (event) => {
        const { lat, lng } = event.target.getLatLng()
        onChange({ lat: Number(lat.toFixed(7)), lng: Number(lng.toFixed(7)) }, movedSource)
      },
    }),
    [onChange, movedSource],
  )

  const validPosition = position && Number.isFinite(Number(position.lat)) && Number.isFinite(Number(position.lng))

  return (
    <div className="space-y-3">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        <Button
          variant={forConcern ? 'primary' : 'secondary'}
          size={forConcern ? 'md' : 'sm'}
          icon={LocateFixed}
          loading={geolocation.status === 'locating'}
          onClick={locateDevice}
          title="Your browser asks before sharing your location. It is used only to place the pin."
        >
          {forConcern ? 'Use my current location' : 'Use my location'}
        </Button>
        <span className="text-xs text-muted">or tap the map to place the pin</span>
      </div>

      <GpsStatus geolocation={geolocation} device={device} />

      <MunicipalityMap config={config} className="h-64 sm:h-80" label={label ?? coverageLabel(config)}>
        <ClickToPlace onPick={(latlng) => onChange({ lat: Number(latlng.lat.toFixed(7)), lng: Number(latlng.lng.toFixed(7)) }, movedSource)} />
        <FlyTo position={flyTarget} />
        {device && <DeviceMarker fix={device} />}
        {validPosition && (
          <Marker
            position={[Number(position.lat), Number(position.lng)]}
            icon={PIN_ICON}
            draggable
            eventHandlers={markerHandlers}
            title={forConcern ? 'Concern location (drag to adjust)' : 'Selected location (drag to adjust)'}
          />
        )}
      </MunicipalityMap>

      {forConcern && device && (
        <div className="space-y-1.5 rounded-lg bg-canvas-raised px-3 py-2 text-xs text-ink-soft ring-1 ring-line">
          <p className="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="size-3 rounded-full ring-2 ring-surface" style={{ background: MAP_COLORS.device }} />
              Your device
            </span>
            <span className="inline-flex items-center gap-1.5">
              <MapPin aria-hidden="true" className="size-4 text-brand-600" />
              Concern location
            </span>
          </p>
          <p>Reporting something you can see from here? Move the pin to where the problem actually is.</p>
        </div>
      )}

      <div className="flex flex-wrap items-start justify-between gap-2 text-xs">
        <div className="min-w-0 space-y-1">
          <p className={error ? 'font-medium text-danger-700' : 'text-muted'} role={error ? 'alert' : undefined}>
            {error ??
              (validPosition
                ? `${forConcern ? 'Concern location' : 'Pin'}: ${formatCoordinates({ lat: Number(position.lat), lng: Number(position.lng) })}`
                : 'No location selected yet.')}
          </p>
          {forConcern && validPosition && !error && source && (
            <p className="flex items-center gap-1.5 text-muted">
              <Crosshair aria-hidden="true" className="size-3.5" />
              {SOURCE_LABELS[source]}
              {source === 'gps' && device ? ` (${formatAccuracy(device.accuracy)})` : ''}
            </p>
          )}
          {forConcern && validPosition && <AddressLine address={address} />}
        </div>
        <button
          type="button"
          onClick={() => setShowManual((open) => !open)}
          className="min-h-9 rounded-md px-2 font-semibold text-brand-700 hover:bg-brand-50"
          aria-expanded={showManual}
        >
          {showManual ? 'Hide coordinates' : 'Enter coordinates'}
        </button>
      </div>

      {showManual && (
        <div className="grid grid-cols-2 gap-3">
          <TextField
            label="Latitude"
            inputMode="decimal"
            value={position?.lat ?? ''}
            onChange={(event) => onChange({ lat: event.target.value === '' ? '' : Number(event.target.value), lng: position?.lng ?? '' }, movedSource)}
          />
          <TextField
            label="Longitude"
            inputMode="decimal"
            value={position?.lng ?? ''}
            onChange={(event) => onChange({ lat: position?.lat ?? '', lng: event.target.value === '' ? '' : Number(event.target.value) }, movedSource)}
          />
        </div>
      )}
    </div>
  )
}
