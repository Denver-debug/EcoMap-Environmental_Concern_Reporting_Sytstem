import clsx from 'clsx'
import { lazy, Suspense, useState } from 'react'
import { useSettings } from '../../hooks/useSettings'
import { ErrorBoundary } from '../ui/ErrorBoundary'
import { Notice } from '../ui/feedback'

// MapLibre (about 300 KB compressed) downloads only when someone opens 3D.
const Map3D = lazy(() => import('./Map3D').then((module) => ({ default: module.Map3D })))

let webglSupport
function webglSupported() {
  if (webglSupport === undefined) {
    try {
      const canvas = document.createElement('canvas')
      webglSupport = Boolean(canvas.getContext('webgl2') ?? canvas.getContext('webgl'))
    } catch {
      webglSupport = false
    }
  }
  return webglSupport
}

/**
 * A 2D map with an optional 3D view. 3D appears only when an administrator
 * enabled it, a 3D style is configured, and the browser supports WebGL;
 * any failure falls back to the 2D map with an explanation.
 */
export function MapViewToggle({ children, destination, destinationLabel, route, device, className }) {
  const { map } = useSettings()
  const [mode, setMode] = useState('2d')
  const [failure, setFailure] = useState(null)
  const available = Boolean(map.enable_3d && map.three_d?.style_url && destination) && webglSupported()

  const fail = (error) => {
    setFailure(error?.message ?? 'The 3D map could not load.')
    setMode('2d')
  }

  return (
    <div className="space-y-2">
      {available && (
        <div role="radiogroup" aria-label="Map view" className="inline-flex rounded-lg bg-canvas p-0.5 text-xs font-semibold ring-1 ring-line">
          {[
            ['2d', '2D map'],
            ['3d', '3D view'],
          ].map(([value, label]) => (
            <button
              key={value}
              type="button"
              role="radio"
              aria-checked={mode === value}
              onClick={() => {
                setFailure(null)
                setMode(value)
              }}
              className={clsx('min-h-9 rounded-md px-3', mode === value ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink')}
              title={value === '3d' ? 'Tilt and rotate the map. 3D buildings appear only where OpenStreetMap has them.' : 'Standard top-down map'}
            >
              {label}
            </button>
          ))}
        </div>
      )}

      {mode === '3d' && available ? (
        <ErrorBoundary onError={fail} fallback={children}>
          <Suspense fallback={<div className={clsx('flex items-center justify-center rounded-xl bg-map-bg text-xs text-muted ring-1 ring-line', className)}>Loading 3D map…</div>}>
            <Map3D destination={destination} destinationLabel={destinationLabel} route={route} device={device} className={className} onFailure={fail} />
          </Suspense>
        </ErrorBoundary>
      ) : (
        children
      )}

      {failure && <Notice tone="attention">3D view unavailable: {failure} Showing the 2D map instead.</Notice>}
      {mode === '3d' && available && (
        <p className="text-[11px] leading-4 text-muted">Drag with two fingers or right-click to tilt and rotate. 3D buildings and terrain come from open data and may be missing in rural areas.</p>
      )}
    </div>
  )
}
