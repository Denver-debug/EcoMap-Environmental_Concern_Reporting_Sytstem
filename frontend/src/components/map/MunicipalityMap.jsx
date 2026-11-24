import 'leaflet/dist/leaflet.css'
import clsx from 'clsx'
import L from 'leaflet'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { GeoJSON, MapContainer, TileLayer, useMap, ZoomControl } from 'react-leaflet'
import { useSettings } from '../../hooks/useSettings'
import { toPoint } from '../../lib/geo'
import { MAP_COLORS } from '../../lib/mapColors'
import { ClusterLayer } from './ClusterLayer'
import { FitButton, FullscreenButton, LayerSwitcher, LocateButton, MapControlPanel } from './MapControls'

const LAYER_KEY = 'ecomap.mapLayer'
const BOUNDARY_STYLE = { color: MAP_COLORS.boundary, weight: 2, dashArray: '6 6', fillColor: MAP_COLORS.boundaryFill, fillOpacity: 0.05 }
const BARANGAY_STYLE = { color: MAP_COLORS.barangay, weight: 1, dashArray: '3 5', fillOpacity: 0 }

function ResizeWatcher() {
  const map = useMap()

  useEffect(() => {
    const observer = new ResizeObserver(() => map.invalidateSize())
    observer.observe(map.getContainer())
    return () => observer.disconnect()
  }, [map])

  return null
}

/** Fit once, the first time there are markers; later refreshes keep the user's view. */
function FitToMarkers({ markers, enabled }) {
  const map = useMap()
  const done = useRef(false)

  useEffect(() => {
    if (!enabled || done.current || markers.length < 2) return
    const bounds = L.latLngBounds(markers.map((marker) => [marker.lat, marker.lng]))
    if (bounds.isValid()) {
      map.fitBounds(bounds.pad(0.15), { maxZoom: 15 })
      done.current = true
    }
  }, [map, markers, enabled])

  return null
}

/** Move only when the focus or municipality changes, never on marker refreshes. */
function Recenter({ lat, lng, zoom }) {
  const map = useMap()
  const first = useRef(true)

  useEffect(() => {
    if (first.current) {
      first.current = false
      return
    }
    map.setView([lat, lng], zoom)
  }, [map, lat, lng, zoom])

  return null
}

function ScrollZoom({ enabled }) {
  const map = useMap()

  useEffect(() => {
    if (enabled) map.scrollWheelZoom.enable()
    else map.scrollWheelZoom.disable()
  }, [map, enabled])

  return null
}

/** Reports the visible area after the map settles, for viewport loading. */
function ViewportReporter({ onChange }) {
  const map = useMap()
  const latest = useRef(onChange)

  useEffect(() => {
    latest.current = onChange
  })

  useEffect(() => {
    let timer
    const report = () => {
      clearTimeout(timer)
      timer = setTimeout(() => latest.current({ bounds: map.getBounds(), zoom: map.getZoom() }), 350)
    }
    map.whenReady(report)
    map.on('moveend', report)
    return () => {
      clearTimeout(timer)
      map.off('moveend', report)
    }
  }, [map])

  return null
}

function readLayer(layers, fallback) {
  try {
    const saved = window.localStorage.getItem(LAYER_KEY)
    if (layers.some((layer) => layer.id === saved)) return saved
  } catch {
    // Storage blocked: use the default.
  }
  return layers.some((layer) => layer.id === fallback) ? fallback : layers[0]?.id
}

/** Focus, then the municipality's configured view, then the platform default. Never the markers. */
function initialView(focus, config, mapSettings) {
  const point = focus ? toPoint(focus.lat, focus.lng) : null
  if (point) return { ...point, zoom: 16 }
  const center = config?.center ? toPoint(config.center.lat, config.center.lng) : null
  if (center) return { ...center, zoom: config.default_zoom ?? 13 }
  return { lat: mapSettings.default_center.lat, lng: mapSettings.default_center.lng, zoom: mapSettings.default_zoom }
}

/**
 * The shared map: base layer switcher, full screen, fit, optional locate,
 * municipal and barangay outlines, and report markers that cluster when
 * crowded. Everything geographic comes from the API; nothing is
 * hard-coded for a particular municipality.
 *
 * `overlay` floats interface over the map, outside the map's own event
 * handling, and goes full screen with it. `zoomPosition` moves the zoom
 * buttons (a Leaflet corner); `framed={false}` drops the rounded border
 * for a map that fills the page.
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
  cluster = false,
  colorBy = 'status',
  scrollWheelZoom = false,
  controls = interactive,
  locate = false,
  fitPoints,
  fitLabel,
  onViewportChange,
  overlay,
  zoomPosition = 'topleft',
  framed = true,
}) {
  const { map: mapSettings } = useSettings()
  const shellRef = useRef(null)
  const [fullscreen, setFullscreen] = useState('off')
  const layers = mapSettings.layers
  const [layerId, setLayerId] = useState(() => readLayer(layers, mapSettings.default_layer))
  const layer = layers.find((item) => item.id === layerId) ?? layers[0]
  const [tilesReady, setTilesReady] = useState(false)
  const [tileTrouble, setTileTrouble] = useState(false)
  const tileStats = useRef({ errors: 0, loaded: 0 })

  const view = initialView(focus, config, mapSettings)
  const [start] = useState(view)

  const chooseLayer = useCallback((id) => {
    setLayerId(id)
    tileStats.current = { errors: 0, loaded: 0 }
    setTileTrouble(false)
    try {
      window.localStorage.setItem(LAYER_KEY, id)
    } catch {
      // The choice still applies to this map.
    }
  }, [])

  const tileHandlers = useMemo(
    () => ({
      load: () => setTilesReady(true),
      tileload: () => {
        tileStats.current.loaded += 1
        if (tileStats.current.loaded === 1) setTileTrouble(false)
      },
      tileerror: () => {
        tileStats.current.errors += 1
        if (tileStats.current.errors >= 4 && tileStats.current.loaded === 0) {
          setTileTrouble(true)
          setTilesReady(true)
        }
      },
    }),
    [],
  )

  const boundaryKey = useMemo(() => (config?.boundary ? JSON.stringify(config.boundary).length : 0), [config])
  const fitTargets = useMemo(() => fitPoints ?? markers.map((marker) => [marker.lat, marker.lng]), [fitPoints, markers])

  return (
    <div
      ref={shellRef}
      className={clsx(
        'map-shell relative isolate overflow-hidden bg-map-bg',
        framed && 'rounded-xl ring-1 ring-line',
        fullscreen === 'fallback' ? 'map-shell--expanded' : className,
        fullscreen === 'native' && 'map-shell--native',
      )}
    >
      <MapContainer
        center={[start.lat, start.lng]}
        zoom={start.zoom}
        // One canvas for vector layers instead of an SVG element each.
        preferCanvas
        scrollWheelZoom={scrollWheelZoom}
        dragging={interactive}
        touchZoom={interactive}
        doubleClickZoom={interactive}
        zoomControl={interactive && zoomPosition === 'topleft'}
        keyboard={interactive}
        attributionControl
        className="size-full"
      >
        <TileLayer
          key={layer.id}
          url={layer.url}
          attribution={layer.attribution}
          maxNativeZoom={layer.max_native_zoom}
          maxZoom={19}
          eventHandlers={tileHandlers}
        />
        {interactive && zoomPosition !== 'topleft' && <ZoomControl position={zoomPosition} />}
        <ResizeWatcher />
        <Recenter lat={view.lat} lng={view.lng} zoom={view.zoom} />
        <FitToMarkers markers={markers} enabled={fitToMarkers} />
        <ScrollZoom enabled={scrollWheelZoom || fullscreen !== 'off'} />
        {onViewportChange && <ViewportReporter onChange={onViewportChange} />}

        {config?.boundary && <GeoJSON key={`boundary-${boundaryKey}`} data={config.boundary} style={BOUNDARY_STYLE} interactive={false} />}
        {config?.barangays
          ?.filter((barangay) => barangay.boundary)
          .map((barangay) => (
            <GeoJSON key={`barangay-${barangay.id}`} data={barangay.boundary} style={BARANGAY_STYLE} interactive={false} />
          ))}

        <ClusterLayer
          markers={markers}
          colorBy={colorBy}
          interactive={interactive}
          renderPopup={renderPopup}
          onMarkerClick={onMarkerClick}
          enabled={cluster}
        />

        {children}

        {interactive && controls && (
          <MapControlPanel>
            <LayerSwitcher layers={layers} value={layer.id} onChange={chooseLayer} />
            <FullscreenButton targetRef={shellRef} mode={fullscreen} onModeChange={setFullscreen} />
            {fitTargets.length > 0 && <FitButton points={fitTargets} label={fitLabel} />}
            {locate && <LocateButton />}
          </MapControlPanel>
        )}
      </MapContainer>

      {overlay}

      {!tilesReady && (
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-[450] flex items-center justify-center bg-map-bg/70">
          <span className="animate-pulse rounded-full bg-surface/90 px-3 py-1 text-xs font-medium text-muted shadow-sm">Loading map…</span>
        </div>
      )}

      {tileTrouble && (
        <p role="status" className="absolute inset-x-2 top-2 z-[900] mr-14 rounded-lg bg-surface/95 px-3 py-2 text-xs text-ink-soft shadow-sm ring-1 ring-line">
          Map images could not be loaded. Check your connection{layers.length > 1 ? ' or try another map style' : ''}. Report pins still work.
        </p>
      )}

      {label && (
        // Top left, beside the zoom buttons: the bottom edge holds the attribution.
        <span
          className={clsx(
            'pointer-events-none absolute top-2.5 z-[500] truncate rounded-md bg-surface/90 px-2 py-1 text-[11px] font-medium text-muted shadow-sm',
            interactive && zoomPosition === 'topleft' ? 'left-[3.25rem] max-w-[calc(100%-7rem)]' : 'left-2.5 max-w-[calc(100%-1.25rem)]',
          )}
        >
          {label}
        </span>
      )}
    </div>
  )
}
