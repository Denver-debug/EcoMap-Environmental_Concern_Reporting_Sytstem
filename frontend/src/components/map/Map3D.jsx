import 'maplibre-gl/dist/maplibre-gl.css'
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url'
import clsx from 'clsx'
import { FullscreenControl, Map as MapLibreMap, Marker, NavigationControl, setWorkerUrl } from 'maplibre-gl'
import { Crosshair, Mountain, Rotate3d } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useSettings } from '../../hooks/useSettings'
import { MAP_COLORS } from '../../lib/mapColors'

// The worker is a separate file; point MapLibre at the copy Vite emits.
setWorkerUrl(workerUrl)

const LOAD_TIMEOUT_MS = 20_000

/** MapLibre has no {s} subdomain placeholder; expand it like Leaflet does. */
function tileUrls(url) {
  return url.includes('{s}') ? ['a', 'b', 'c'].map((subdomain) => url.replace('{s}', subdomain)) : [url]
}

function satelliteStyle(layer) {
  return {
    version: 8,
    sources: {
      imagery: { type: 'raster', tiles: tileUrls(layer.url), tileSize: 256, maxzoom: layer.max_native_zoom ?? 18, attribution: layer.attribution },
    },
    layers: [{ id: 'imagery', type: 'raster', source: 'imagery' }],
  }
}

function lineFeature(coordinates) {
  return { type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: coordinates ?? [] } }
}

function pointFeature(point) {
  return { type: 'FeatureCollection', features: point ? [{ type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: [point.lng, point.lat] } }] : [] }
}

/** Real elevation (when configured) and the route/device overlays. */
function addOverlays(map, threeD, overlays) {
  if (threeD.terrain_url && !map.getSource('terrain')) {
    map.addSource('terrain', {
      type: 'raster-dem',
      tiles: tileUrls(threeD.terrain_url),
      tileSize: 256,
      maxzoom: 15,
      encoding: threeD.terrain_encoding ?? 'terrarium',
      attribution: threeD.terrain_attribution ?? undefined,
    })
    map.setTerrain({ source: 'terrain', exaggeration: 1 })
  }

  if (!map.getSource('route')) {
    map.addSource('route', { type: 'geojson', data: lineFeature(overlays.route) })
    map.addLayer({ id: 'route-casing', type: 'line', source: 'route', paint: { 'line-color': MAP_COLORS.routeCasing, 'line-width': 9, 'line-opacity': 0.9 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })
    map.addLayer({ id: 'route-line', type: 'line', source: 'route', paint: { 'line-color': MAP_COLORS.route, 'line-width': 5 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })
  }

  if (!map.getSource('device')) {
    map.addSource('device', { type: 'geojson', data: pointFeature(overlays.device) })
    map.addLayer({ id: 'device', type: 'circle', source: 'device', paint: { 'circle-radius': 8, 'circle-color': MAP_COLORS.device, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 3 } })
  }
}

/**
 * Optional 3D view with tilt and rotation. Uses the configured MapLibre
 * style (OpenStreetMap vector data, with 3D buildings only where OSM has
 * them) or satellite imagery, plus real elevation tiles when configured.
 * Nothing here is generated: where data is missing, the map is flat.
 */
export function Map3D({ destination, destinationLabel = 'Report location', route, device, className, onFailure }) {
  const { map: mapSettings } = useSettings()
  const threeD = mapSettings.three_d
  const satellite = mapSettings.layers.find((layer) => layer.id === 'satellite')
  const [base, setBase] = useState('map')
  const [ready, setReady] = useState(false)
  const containerRef = useRef(null)
  const shellRef = useRef(null)
  const mapRef = useRef(null)
  const overlays = useRef({ route, device })
  const failureRef = useRef(onFailure)

  useEffect(() => {
    overlays.current = { route, device }
    failureRef.current = onFailure
  })

  useEffect(() => {
    const style = base === 'satellite' && satellite ? satelliteStyle(satellite) : threeD.style_url
    let map
    try {
      map = new MapLibreMap({
        container: containerRef.current,
        style,
        center: [destination.lng, destination.lat],
        zoom: 16,
        pitch: 60,
        bearing: -20,
        maxPitch: 75,
        attributionControl: { compact: true },
      })
    } catch (error) {
      failureRef.current?.(error)
      return undefined
    }

    mapRef.current = map
    map.addControl(new NavigationControl({ visualizePitch: true }), 'top-right')
    map.addControl(new FullscreenControl({ container: shellRef.current }), 'top-right')

    const marker = new Marker({ color: MAP_COLORS.boundary }).setLngLat([destination.lng, destination.lat]).addTo(map)
    marker.getElement().setAttribute('title', destinationLabel)
    marker.getElement().setAttribute('aria-label', destinationLabel)

    const timeout = setTimeout(() => {
      if (!map.loaded()) failureRef.current?.(new Error('The 3D map took too long to load.'))
    }, LOAD_TIMEOUT_MS)

    map.on('load', () => {
      clearTimeout(timeout)
      try {
        addOverlays(map, threeD, overlays.current)
      } catch {
        // Terrain or overlays are extras; the map itself still works.
      }
      setReady(true)
    })
    map.on('webglcontextlost', () => failureRef.current?.(new Error('The graphics context was lost.')))
    map.on('error', (event) => {
      // Tile errors are recoverable; a style that cannot be fetched is not.
      const failedUrl = event?.error?.url ?? ''
      if (!map.isStyleLoaded() && typeof style === 'string' && failedUrl.startsWith(style)) failureRef.current?.(event.error)
    })

    return () => {
      clearTimeout(timeout)
      marker.remove()
      map.remove()
      mapRef.current = null
    }
  }, [base, destination.lat, destination.lng, destinationLabel, satellite, threeD])

  useEffect(() => {
    const map = mapRef.current
    if (!ready || !map) return
    map.getSource('route')?.setData(lineFeature(route))
    map.getSource('device')?.setData(pointFeature(device))
  }, [ready, route, device])

  function flyToReport() {
    mapRef.current?.flyTo({ center: [destination.lng, destination.lat], zoom: 17, pitch: 60, bearing: -20, duration: 1600, essential: true })
  }

  function topDown() {
    mapRef.current?.easeTo({ pitch: 0, bearing: 0, duration: 800 })
  }

  return (
    <div ref={shellRef} className={clsx('map-3d relative isolate overflow-hidden rounded-xl bg-map-bg ring-1 ring-line', className)}>
      <div ref={containerRef} className="size-full" />
      {!ready && (
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 flex items-center justify-center bg-map-bg/70">
          <span className="animate-pulse rounded-full bg-surface/90 px-3 py-1 text-xs font-medium text-muted shadow-sm">Loading 3D map…</span>
        </div>
      )}
      <div className="absolute top-2.5 left-2.5 z-10 flex flex-wrap gap-1.5">
        <button type="button" onClick={flyToReport} className="map-3d-button" title="Fly to the report location">
          <Crosshair aria-hidden="true" className="size-4" />
          Fly to report
        </button>
        <button type="button" onClick={topDown} className="map-3d-button" title="Return to a flat, north-up view">
          <Rotate3d aria-hidden="true" className="size-4" />
          Top-down
        </button>
        {satellite && (
          <button
            type="button"
            onClick={() => {
              setReady(false)
              setBase((current) => (current === 'map' ? 'satellite' : 'map'))
            }}
            className="map-3d-button"
            aria-pressed={base === 'satellite'}
            title="Switch between the map and satellite imagery"
          >
            <Mountain aria-hidden="true" className="size-4" />
            {base === 'satellite' ? 'Map' : 'Satellite'}
          </button>
        )}
      </div>
    </div>
  )
}
