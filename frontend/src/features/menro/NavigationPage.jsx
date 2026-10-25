import { keepPreviousData, useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import L from 'leaflet'
import {
  ArrowLeft,
  CircleAlert,
  CircleCheck,
  ExternalLink,
  Footprints,
  LoaderCircle,
  LocateFixed,
  MapPinned,
  Navigation,
  Pause,
  Car,
  Square,
  WifiOff,
} from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Circle, CircleMarker, Marker, Polyline, useMap, useMapEvents } from 'react-leaflet'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { MapViewToggle } from '../../components/map/MapViewToggle'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useGeolocation } from '../../hooks/useGeolocation'
import { useOnlineStatus } from '../../hooks/useOnlineStatus'
import { useSettings } from '../../hooks/useSettings'
import { useWatchPosition } from '../../hooks/useWatchPosition'
import { api } from '../../lib/api'
import { evaluateFix, formatAccuracy, formatCoordinates, formatDistance, formatDuration, hasArrived, haversineMeters, roundCoordinate, toPoint } from '../../lib/geo'
import { coverageLabel } from '../../lib/map'
import { MAP_COLORS } from '../../lib/mapColors'
import { mapConfigQuery } from '../../lib/queries'

const DESTINATION_ICON = L.divIcon({
  className: 'ecomap-pin',
  html: `<svg width="34" height="44" viewBox="0 0 34 44" aria-hidden="true"><path d="M17 1C8.2 1 1 8 1 16.6 1 28.4 17 43 17 43s16-14.6 16-26.4C33 8 25.8 1 17 1Z" fill="${MAP_COLORS.boundary}" stroke="#fff" stroke-width="2"/><path d="M12 9v15M12 9.5h10l-2.5 3.5 2.5 3.5H12" fill="#fff" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>`,
  iconSize: [34, 44],
  iconAnchor: [17, 43],
})

const START_ICON = L.divIcon({
  className: 'ecomap-pin',
  html: `<span class="nav-start-marker">A</span>`,
  iconSize: [24, 24],
  iconAnchor: [12, 12],
})

const GPS_LABELS = {
  idle: { label: 'Location not shared', tone: 'neutral' },
  locating: { label: 'Locating…', tone: 'info', busy: true },
  success: { label: 'Location found', tone: 'good' },
  active: { label: 'GPS active', tone: 'good' },
  paused: { label: 'Paused while this tab is hidden', tone: 'attention', icon: Pause },
  denied: { label: 'Location permission denied', tone: 'danger' },
  unavailable: { label: 'GPS signal unavailable', tone: 'danger' },
  timeout: { label: 'GPS timed out', tone: 'attention' },
  insecure: { label: 'Location needs HTTPS', tone: 'danger' },
  unsupported: { label: 'Location not supported', tone: 'danger' },
}

const CHIP_TONES = {
  neutral: 'bg-canvas-raised text-ink-soft ring-line-strong',
  info: 'bg-water-50 text-water-700 ring-water-100',
  good: 'bg-brand-50 text-brand-800 ring-brand-200',
  attention: 'bg-attention-50 text-attention-700 ring-attention-100',
  danger: 'bg-danger-50 text-danger-700 ring-danger-100',
}

function GpsChip({ status, accuracy }) {
  const state = GPS_LABELS[status] ?? GPS_LABELS.idle
  const Icon = state.icon ?? (state.busy ? LoaderCircle : state.tone === 'good' ? CircleCheck : state.tone === 'neutral' ? LocateFixed : CircleAlert)

  return (
    <p aria-live="polite" className={clsx('inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1', CHIP_TONES[state.tone])}>
      <Icon aria-hidden="true" className={clsx('size-3.5', state.busy && 'animate-spin')} />
      {state.label}
      {(status === 'active' || status === 'success') && accuracy !== undefined && ` (${formatAccuracy(accuracy)})`}
    </p>
  )
}

/** Imperative map moves requested from outside the map (panel buttons). */
function MapCommands({ command, follow, device, onUserPan }) {
  const map = useMap()
  useMapEvents({ dragstart: onUserPan })

  useEffect(() => {
    if (!command) return
    if (command.points.length === 1) map.flyTo(command.points[0], Math.max(map.getZoom(), 17), { duration: 0.6 })
    else if (command.points.length > 1) map.flyToBounds(L.latLngBounds(command.points), { padding: [56, 56], maxZoom: 17, duration: 0.6 })
  }, [command, map])

  useEffect(() => {
    if (follow && device) map.panTo([device.lat, device.lng], { animate: true })
  }, [follow, device, map])

  return null
}

function ClickToPlace({ onPick }) {
  useMapEvents({ click: (event) => onPick({ lat: Number(event.latlng.lat.toFixed(6)), lng: Number(event.latlng.lng.toFixed(6)) }) })
  return null
}

function RouteLayers({ routes, selectedIndex, onSelect }) {
  const lines = useMemo(() => (routes ?? []).map((route) => route.geometry.coordinates.map(([lng, lat]) => [lat, lng])), [routes])

  return (
    <>
      {lines.map((positions, index) =>
        index === selectedIndex ? null : (
          <Polyline
            key={`alternative-${index}`}
            positions={positions}
            pathOptions={{ color: MAP_COLORS.routeAlternative, weight: 5, opacity: 0.75, dashArray: '8 8' }}
            eventHandlers={{ click: () => onSelect(index) }}
          />
        ),
      )}
      {lines[selectedIndex] && (
        <>
          <Polyline positions={lines[selectedIndex]} pathOptions={{ color: MAP_COLORS.routeCasing, weight: 9, opacity: 0.9 }} interactive={false} />
          <Polyline positions={lines[selectedIndex]} pathOptions={{ color: MAP_COLORS.route, weight: 5, opacity: 0.95 }} interactive={false} />
        </>
      )}
    </>
  )
}

function DeviceMarker({ fix }) {
  return (
    <>
      <Circle center={[fix.lat, fix.lng]} radius={fix.accuracy} pathOptions={{ color: MAP_COLORS.device, weight: 1, fillColor: MAP_COLORS.device, fillOpacity: 0.12 }} interactive={false} />
      <CircleMarker center={[fix.lat, fix.lng]} radius={8} pathOptions={{ color: '#ffffff', weight: 3, fillColor: MAP_COLORS.device, fillOpacity: 1 }} interactive={false} />
    </>
  )
}

function ChoiceGroup({ legend, value, onChange, options }) {
  return (
    <fieldset className="min-w-0">
      <legend className="mb-1.5 text-sm font-medium text-ink">{legend}</legend>
      <div className="grid grid-cols-2 gap-2">
        {options.map((option) => (
          <label
            key={option.value}
            className={clsx(
              'flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border px-2 text-sm font-semibold transition-colors has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-brand-100',
              value === option.value ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-line-strong bg-surface text-ink-soft hover:border-brand-200',
            )}
          >
            <input type="radio" className="sr-only" checked={value === option.value} onChange={() => onChange(option.value)} />
            {option.icon && <option.icon aria-hidden="true" className="size-4" />}
            {option.label}
          </label>
        ))}
      </div>
    </fieldset>
  )
}

function ExternalDirections({ destination, profile }) {
  const google = `https://www.google.com/maps/dir/?api=1&destination=${destination.lat},${destination.lng}&travelmode=${profile === 'walking' ? 'walking' : 'driving'}`
  const osm = `https://www.openstreetmap.org/directions?engine=fossgis_osrm_${profile === 'walking' ? 'foot' : 'car'}&route=%3B${destination.lat}%2C${destination.lng}`

  return (
    <div className="space-y-2">
      <p className="text-xs text-muted">Open the destination in another map app. Your current position is not included in these links.</p>
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" size="sm" href={google} target="_blank" rel="noopener noreferrer" iconRight={ExternalLink}>
          Google Maps
        </Button>
        <Button variant="secondary" size="sm" href={osm} target="_blank" rel="noopener noreferrer" iconRight={ExternalLink}>
          OpenStreetMap
        </Button>
      </div>
    </div>
  )
}

/**
 * Directions from a MENRO officer to a report. The officer's position is
 * read only after they ask (or start live navigation), stays in this page,
 * and is sent only to plan the route. Nothing is saved or shown to others.
 */
export function NavigationPage() {
  const { id } = useParams()
  const location = useLocation()
  const navigate = useNavigate()
  const { navigation: navigationSettings } = useSettings()
  const online = useOnlineStatus()

  const concern = useQuery({
    queryKey: ['menro', 'concern', Number(id)],
    queryFn: () => api.get(`/menro/concerns/${id}`).then((response) => response.data),
  })
  const config = useQuery(mapConfigQuery(concern.data?.municipality?.id))
  useDocumentTitle(concern.data ? `Directions · ${concern.data.reference}` : 'Directions')

  const destination = concern.data ? toPoint(concern.data.latitude, concern.data.longitude) : null
  const routingAvailable = navigationSettings.routing_available

  const [startMode, setStartMode] = useState('device')
  const [profile, setProfile] = useState(navigationSettings.default_profile ?? 'driving')
  const [routeOrigin, setRouteOrigin] = useState(null)
  const [routeIndex, setRouteIndex] = useState(0)
  const [device, setDevice] = useState(null)
  const [manualStart, setManualStart] = useState(null)
  const [live, setLive] = useState(false)
  const [follow, setFollow] = useState(false)
  const [arrived, setArrived] = useState(false)
  const [rerouting, setRerouting] = useState(false)
  const [command, setCommand] = useState(null)
  const rerouteState = useRef({ offRouteCount: 0, lastRequestAt: 0 })

  const requestRoute = useCallback((origin) => {
    rerouteState.current = { offRouteCount: 0, lastRequestAt: Date.now() }
    setRouteIndex(0)
    setRouteOrigin({ lat: origin.lat, lng: origin.lng })
  }, [])

  const locator = useGeolocation({ fallback: 'Choose a start point on the map, or open the destination in another map app.' })
  const onLocated = useCallback(
    (fix) => {
      setDevice(fix)
      setStartMode('device')
      setManualStart(null)
      requestRoute(fix)
      setCommand({ points: [[fix.lat, fix.lng]], at: Date.now() })
    },
    [requestRoute],
  )

  // Arriving from "Navigate to report" is the officer's request to locate.
  // A direct visit or reload never asks for location on its own.
  const autoLocate = Boolean(location.state?.autoLocate)
  const autoStarted = useRef(false)
  const { locate } = locator
  useEffect(() => {
    if (!autoLocate || autoStarted.current) return
    autoStarted.current = true
    navigate(location.pathname, { replace: true, state: null })
    locate(onLocated)
  }, [autoLocate, locate, onLocated, navigate, location.pathname])

  const route = useQuery({
    queryKey: ['menro', 'route', Number(id), profile, routeOrigin && [roundCoordinate(routeOrigin.lat), roundCoordinate(routeOrigin.lng)]],
    queryFn: ({ signal }) =>
      api.get(`/menro/concerns/${id}/route`, { from_lat: routeOrigin.lat, from_lng: routeOrigin.lng, profile }, { signal }).then((response) => response.data),
    enabled: routingAvailable && Boolean(routeOrigin && destination) && online,
    staleTime: Infinity,
    retry: false,
    placeholderData: keepPreviousData,
  })
  const routes = route.data?.routes ?? []
  const selected = routes[routeIndex] ?? routes[0]

  const handleFix = (fix) => {
    setDevice(fix)
    setRerouting(false)
    if (startMode !== 'device') return
    if (destination && hasArrived(fix, destination)) setArrived(true)

    if (!routeOrigin) {
      requestRoute(fix)
      return
    }

    const result = evaluateFix({
      fix,
      coordinates: selected?.geometry.coordinates,
      offRouteCount: rerouteState.current.offRouteCount,
      lastRequestAt: rerouteState.current.lastRequestAt,
      now: Date.now(),
      online,
    })
    rerouteState.current.offRouteCount = result.offRouteCount
    if (result.reroute && routingAvailable) {
      setRerouting(true)
      requestRoute(fix)
    }
  }

  const watcher = useWatchPosition(live, { onFix: handleFix })

  function startLive() {
    watcher.reset()
    setStartMode('device')
    setManualStart(null)
    setArrived(false)
    setFollow(true)
    setLive(true)
  }

  function stopLive() {
    setLive(false)
    setFollow(false)
    setRerouting(false)
  }

  function chooseStartMode(mode) {
    setStartMode(mode)
    if (mode === 'manual') stopLive()
  }

  const startPoint = startMode === 'manual' ? manualStart : device
  const fitPoints = useMemo(() => {
    const points = selected ? selected.geometry.coordinates.map(([lng, lat]) => [lat, lng]) : []
    if (startPoint) points.push([startPoint.lat, startPoint.lng])
    if (destination) points.push([destination.lat, destination.lng])
    return points
  }, [selected, startPoint, destination])

  if (concern.isLoading) return <PageLoader label="Loading report" />
  if (concern.isError) return <ErrorState error={concern.error} onRetry={concern.refetch} />

  const data = concern.data
  const backLink = (
    <Link to={`/menro/concerns/${data.id}`} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
      <ArrowLeft aria-hidden="true" className="size-4" />
      Back to {data.reference}
    </Link>
  )

  if (!destination) {
    return (
      <div className="space-y-4">
        {backLink}
        <h1 className="text-2xl font-bold">Directions unavailable</h1>
        <Notice tone="attention">This report has no valid map location, so directions cannot be planned. Check the report's location details instead.</Notice>
      </div>
    )
  }

  if (!data.permissions?.can_navigate) {
    return (
      <div className="space-y-4">
        {backLink}
        <h1 className="text-2xl font-bold">Directions to {data.reference}</h1>
        <Notice tone="info">Directions are available to this municipality's MENRO administrators and the staff member assigned to the report.</Notice>
      </div>
    )
  }

  const gpsStatus = live ? watcher.status : locator.status
  const gpsError = live ? watcher.error : locator.error
  const straightLine = startPoint ? haversineMeters(startPoint, destination) : null
  const recenterTarget = device ?? manualStart

  return (
    <div className="space-y-4">
      {backLink}
      <header className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div className="min-w-0">
          <p className="eyebrow">
            Navigation · <span className="font-mono tracking-normal normal-case">{data.reference}</span>
          </p>
          <h1 className="mt-1 text-2xl leading-tight font-bold tracking-tight">Directions to {data.category.name}</h1>
        </div>
        <GpsChip status={gpsStatus} accuracy={device?.accuracy} />
      </header>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_23rem]">
        <div className="min-w-0 space-y-2">
          <MapViewToggle
            destination={destination}
            destinationLabel={`Report ${data.reference}`}
            route={selected?.geometry.coordinates}
            device={device}
            className="h-[55dvh] min-h-80 lg:h-[calc(100dvh-12rem)]"
          >
            <MunicipalityMap
              config={config.data}
              focus={destination}
              fitPoints={fitPoints}
              fitLabel="Fit route and destination"
              scrollWheelZoom
              className="h-[55dvh] min-h-80 lg:h-[calc(100dvh-12rem)]"
              label={coverageLabel(config.data)}
            >
              <RouteLayers routes={routes} selectedIndex={selected ? routes.indexOf(selected) : -1} onSelect={setRouteIndex} />
              {startMode === 'manual' && (
                <ClickToPlace
                  onPick={(point) => {
                    setManualStart(point)
                    requestRoute(point)
                  }}
                />
              )}
              {startPoint && startMode === 'manual' && <Marker position={[startPoint.lat, startPoint.lng]} icon={START_ICON} title="Start point" />}
              {device && <DeviceMarker fix={device} />}
              <Marker position={[destination.lat, destination.lng]} icon={DESTINATION_ICON} title={`Report location (${data.reference})`} />
              <MapCommands command={command} follow={follow && live} device={device} onUserPan={() => setFollow(false)} />
            </MunicipalityMap>
          </MapViewToggle>
          <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs font-medium text-ink-soft">
            <li className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="size-3 rounded-full ring-2 ring-surface" style={{ background: MAP_COLORS.device }} /> You
            </li>
            <li className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="nav-start-marker !size-4 !text-[9px]">A</span> Chosen start
            </li>
            <li className="inline-flex items-center gap-1.5">
              {/* On a white chip, like the marker on the map, so it shows in dark mode too. */}
              <MapPinned aria-hidden="true" className="size-4 rounded bg-white p-px" style={{ color: MAP_COLORS.boundary }} /> Report (destination)
            </li>
            <li className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="h-1 w-5 rounded-full" style={{ background: MAP_COLORS.route }} /> Route
            </li>
            <li className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="h-0 w-5 border-t-2 border-dashed" style={{ borderColor: MAP_COLORS.routeAlternative }} /> Alternative
            </li>
          </ul>
        </div>

        <aside aria-label="Directions" className="min-w-0 space-y-4">
          <Card>
            <div className="space-y-1.5 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={data.status} />
                {data.priority === 'high' && <span className="text-xs font-semibold text-attention-700">High priority</span>}
              </div>
              {data.location_address && <p className="text-ink">{data.location_address}</p>}
              {data.location_description && <p className="text-muted">{data.location_description}</p>}
              <p className="tabular text-xs text-muted">{formatCoordinates(destination, 6)}</p>
            </div>
          </Card>

          <Card title="Start point">
            <div className="space-y-4">
              <ChoiceGroup
                legend="Start from"
                value={startMode}
                onChange={chooseStartMode}
                options={[
                  { value: 'device', label: 'My location', icon: LocateFixed },
                  { value: 'manual', label: 'Choose on map', icon: MapPinned },
                ]}
              />
              {startMode === 'manual' ? (
                <p className="text-sm text-muted">{manualStart ? 'Start point set. Tap the map again to move it.' : 'Tap the map to set where you are starting from.'}</p>
              ) : (
                <div className="flex flex-wrap gap-2">
                  {!live && (
                    <Button variant="secondary" icon={LocateFixed} loading={locator.status === 'locating'} onClick={() => locate(onLocated)}>
                      {device ? 'Update my location' : 'Find my location'}
                    </Button>
                  )}
                  {navigationSettings.live_enabled &&
                    (live ? (
                      <Button variant="danger" icon={Square} onClick={stopLive}>
                        Stop live navigation
                      </Button>
                    ) : (
                      <Button icon={Navigation} onClick={startLive}>
                        Start live navigation
                      </Button>
                    ))}
                </div>
              )}
              {gpsError && <Notice tone="attention">{gpsError}</Notice>}
              {live && (
                <p className="text-xs text-muted">
                  Live navigation follows your position and plans a new route if you leave this one. It stops when you press Stop, leave this page, or switch to another tab.
                </p>
              )}
              {!navigationSettings.live_enabled && startMode === 'device' && <p className="text-xs text-muted">Live navigation is turned off by the system administrator.</p>}
              <div className="flex flex-wrap gap-2">
                <Button variant="ghost" size="sm" icon={LocateFixed} disabled={!recenterTarget} onClick={() => {
                  setFollow(live)
                  setCommand({ points: [[recenterTarget.lat, recenterTarget.lng]], at: Date.now() })
                }}>
                  Recenter on me
                </Button>
                <Button variant="ghost" size="sm" icon={MapPinned} onClick={() => {
                  setFollow(false)
                  setCommand({ points: fitPoints, at: Date.now() })
                }}>
                  Fit route and destination
                </Button>
              </div>
            </div>
          </Card>

          <Card title="Route">
            <div className="space-y-4">
              <ChoiceGroup
                legend="Travel by"
                value={profile}
                onChange={(value) => {
                  setProfile(value)
                  setRouteIndex(0)
                }}
                options={[
                  { value: 'driving', label: 'Vehicle', icon: Car },
                  { value: 'walking', label: 'Walking', icon: Footprints },
                ]}
              />

              {!online && (
                <Notice tone="attention" icon={WifiOff}>
                  You are offline. The last route stays on the map and updates when you reconnect.
                </Notice>
              )}
              {arrived && (
                <Notice tone="success" title="You have arrived">
                  You are within about 30 m of the report.{' '}
                  {live && (
                    <button type="button" className="font-semibold underline" onClick={stopLive}>
                      Stop live navigation
                    </button>
                  )}
                </Notice>
              )}

              {!routingAvailable ? (
                <Notice tone="info">In-app road directions are not available on this server. Use another map app below.</Notice>
              ) : !routeOrigin ? (
                <p className="text-sm text-muted">Set a start point to plan a road route.</p>
              ) : route.isFetching && !route.data ? (
                <p className="flex items-center gap-2 text-sm text-muted" aria-live="polite">
                  <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
                  Planning a route…
                </p>
              ) : route.isError && !route.data ? (
                <Notice tone="danger" title="No route">
                  {route.error.message}
                </Notice>
              ) : selected ? (
                <div className="space-y-3">
                  <div aria-live="polite">
                    <p className="font-display text-2xl font-bold text-ink">
                      {formatDistance(selected.distance_m)} <span className="text-base font-semibold text-muted">· about {formatDuration(selected.duration_s)}</span>
                    </p>
                    <p className="text-xs text-muted">
                      {rerouting || (route.isFetching && route.data) ? 'Updating the route…' : `Estimated by ${route.data.provider}. Does not include live traffic.`}
                    </p>
                    {route.isError && <p className="mt-1 text-xs font-medium text-danger-700">Could not update the route: {route.error.message}</p>}
                  </div>

                  {routes.length > 1 && (
                    <fieldset className="space-y-1.5">
                      <legend className="mb-1 text-sm font-medium text-ink">Other routes</legend>
                      {routes.map((option, index) => (
                        <label key={index} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-line px-3 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                          <input type="radio" name="route" checked={option === selected} onChange={() => setRouteIndex(index)} className="size-4 accent-primary" />
                          <span className="font-semibold text-ink">Route {index + 1}</span>
                          <span className="tabular text-muted">
                            {formatDistance(option.distance_m)} · {formatDuration(option.duration_s)}
                          </span>
                        </label>
                      ))}
                    </fieldset>
                  )}

                  {selected.steps.length > 0 && (
                    <details className="accordion rounded-lg ring-1 ring-line">
                      <summary className="min-h-11 cursor-pointer px-3 py-2.5 text-sm font-semibold text-ink">Step-by-step directions ({selected.steps.length})</summary>
                      <ol className="max-h-72 space-y-2 overflow-y-auto px-3 pb-3 text-sm">
                        {selected.steps.map((step, index) => (
                          <li key={index} className="flex justify-between gap-3 border-t border-line pt-2 first:border-0 first:pt-0">
                            <span className="text-ink-soft">{step.instruction}</span>
                            {step.distance_m > 0 && <span className="tabular shrink-0 text-xs text-muted">{formatDistance(step.distance_m)}</span>}
                          </li>
                        ))}
                      </ol>
                    </details>
                  )}
                  {route.data.attribution && <p className="text-[11px] text-muted" dangerouslySetInnerHTML={{ __html: route.data.attribution }} />}
                </div>
              ) : null}

              {straightLine !== null && <p className="text-xs text-muted">Straight-line distance from your start: {formatDistance(straightLine)}.</p>}
            </div>
          </Card>

          <Card title="Other map apps">
            <ExternalDirections destination={destination} profile={profile} />
          </Card>

          <p className="text-xs text-muted">
            Your position is used only on this page to plan the route. It is never saved or shown to anyone else.
          </p>
        </aside>
      </div>
    </div>
  )
}
