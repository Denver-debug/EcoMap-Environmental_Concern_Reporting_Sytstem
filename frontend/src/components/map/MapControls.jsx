import clsx from 'clsx'
import L from 'leaflet'
import { Expand, Layers, LoaderCircle, LocateFixed, Minimize, Scan } from 'lucide-react'
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react'
import { Circle, CircleMarker, useMap } from 'react-leaflet'
import { useGeolocation } from '../../hooks/useGeolocation'
import { MAP_COLORS } from '../../lib/mapColors'

const BUTTON = 'inline-flex size-10 items-center justify-center rounded-lg bg-surface/95 text-ink-soft shadow-sm ring-1 ring-line-strong backdrop-blur-sm transition-colors hover:bg-canvas-raised hover:text-ink disabled:cursor-not-allowed disabled:opacity-50'

/** Stack of map buttons. Clicks and scrolls stay out of the map underneath. */
export function MapControlPanel({ children, position = 'top-right' }) {
  const ref = useCallback((node) => {
    if (node) {
      L.DomEvent.disableClickPropagation(node)
      L.DomEvent.disableScrollPropagation(node)
    }
  }, [])

  return (
    <div
      ref={ref}
      className={clsx(
        'absolute z-[1000] flex flex-col items-end gap-1.5',
        position === 'top-right' && 'top-2.5 right-2.5',
        position === 'bottom-right' && 'right-2.5 bottom-8',
      )}
    >
      {children}
    </div>
  )
}

export function MapButton({ label, icon: Icon, onClick, pressed, disabled, busy, className }) {
  return (
    <button
      type="button"
      className={clsx(BUTTON, pressed && 'bg-brand-50 text-brand-700 ring-brand-200', className)}
      onClick={onClick}
      aria-label={label}
      aria-pressed={pressed}
      title={label}
      disabled={disabled}
    >
      {busy ? <LoaderCircle aria-hidden="true" className="size-5 animate-spin" /> : <Icon aria-hidden="true" className="size-5" />}
    </button>
  )
}

/** Choose the base map: street, satellite imagery, or terrain. */
export function LayerSwitcher({ layers, value, onChange }) {
  const [open, setOpen] = useState(false)
  const id = useId()
  const rootRef = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    const close = (event) => {
      if (event.type === 'keydown' ? event.key === 'Escape' : !rootRef.current?.contains(event.target)) setOpen(false)
    }
    document.addEventListener('pointerdown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('pointerdown', close)
      document.removeEventListener('keydown', close)
    }
  }, [open])

  if (layers.length < 2) return null

  return (
    <div ref={rootRef} className="relative">
      <button
        type="button"
        className={clsx(BUTTON, open && 'bg-brand-50 text-brand-700')}
        onClick={() => setOpen((current) => !current)}
        aria-expanded={open}
        aria-controls={id}
        aria-label="Map style"
        title="Map style: street, satellite, or terrain"
      >
        <Layers aria-hidden="true" className="size-5" />
      </button>
      {open && (
        <fieldset id={id} className="absolute top-0 right-12 w-44 rounded-xl bg-surface p-2 shadow-[var(--shadow-raised)] ring-1 ring-line">
          <legend className="sr-only">Map style</legend>
          {layers.map((layer) => (
            <label key={layer.id} className="flex min-h-10 cursor-pointer items-center gap-2.5 rounded-lg px-2 text-sm text-ink hover:bg-canvas-raised has-[:checked]:font-semibold has-[:checked]:text-brand-700">
              <input
                type="radio"
                name={`${id}-layer`}
                value={layer.id}
                checked={value === layer.id}
                onChange={() => {
                  onChange(layer.id)
                  setOpen(false)
                }}
                className="size-4 accent-[var(--color-brand-600)]"
              />
              {layer.label}
            </label>
          ))}
        </fieldset>
      )}
    </div>
  )
}

/**
 * Full-screen map. Uses the Fullscreen API where available and a fixed
 * overlay elsewhere (iPhone Safari cannot full-screen an element).
 */
export function FullscreenButton({ targetRef, mode, onModeChange }) {
  useEffect(() => {
    const sync = () => {
      if (!document.fullscreenElement && mode === 'native') onModeChange('off')
    }
    document.addEventListener('fullscreenchange', sync)
    return () => document.removeEventListener('fullscreenchange', sync)
  }, [mode, onModeChange])

  useEffect(() => {
    if (mode === 'off') return undefined
    // Browsers usually exit native full screen on Escape themselves; this
    // covers the overlay and any browser that passes the key to the page.
    const exit = (event) => {
      if (event.key !== 'Escape') return
      if (mode === 'native') document.exitFullscreen?.().catch(() => {})
      onModeChange('off')
    }
    document.addEventListener('keydown', exit)
    if (mode === 'fallback') document.body.classList.add('overflow-hidden')
    return () => {
      document.removeEventListener('keydown', exit)
      document.body.classList.remove('overflow-hidden')
    }
  }, [mode, onModeChange])

  async function toggle() {
    if (mode === 'native') {
      await document.exitFullscreen?.().catch(() => {})
      onModeChange('off')
      return
    }
    if (mode === 'fallback') {
      onModeChange('off')
      return
    }

    const target = targetRef.current
    if (document.fullscreenEnabled && target?.requestFullscreen) {
      try {
        await target.requestFullscreen()
        onModeChange('native')
        return
      } catch {
        // Fall through to the overlay.
      }
    }
    onModeChange('fallback')
  }

  const expanded = mode !== 'off'
  return <MapButton label={expanded ? 'Exit full screen' : 'Full screen map'} icon={expanded ? Minimize : Expand} onClick={toggle} pressed={expanded} />
}

/** Zoom to show every given point (markers, or a route and its ends). */
export function FitButton({ points, label = 'Fit all to view' }) {
  const map = useMap()
  const valid = useMemo(() => (points ?? []).filter((point) => Number.isFinite(point?.[0]) && Number.isFinite(point?.[1])), [points])

  function fit() {
    if (valid.length === 1) map.flyTo(valid[0], Math.max(map.getZoom(), 16), { duration: 0.5 })
    else map.flyToBounds(L.latLngBounds(valid), { padding: [48, 48], maxZoom: 17, duration: 0.6 })
  }

  return <MapButton label={label} icon={Scan} onClick={fit} disabled={valid.length === 0} />
}

/** One-off "where am I" on the map. Nothing is stored or sent. */
export function LocateButton() {
  const map = useMap()
  const geolocation = useGeolocation({ fallback: 'You can still move the map yourself.' })
  const [fix, setFix] = useState(null)
  const color = MAP_COLORS.device

  function locate() {
    geolocation.locate((position) => {
      setFix(position)
      map.flyTo([position.lat, position.lng], Math.max(map.getZoom(), 16), { duration: 0.6 })
    })
  }

  return (
    <>
      <MapButton label="Show my location" icon={LocateFixed} onClick={locate} busy={geolocation.status === 'locating'} />
      {geolocation.error && (
        <p role="alert" className="max-w-56 rounded-lg bg-surface px-2.5 py-1.5 text-xs text-ink-soft shadow-sm ring-1 ring-line">
          {geolocation.error}
        </p>
      )}
      {fix && (
        <>
          <Circle center={[fix.lat, fix.lng]} radius={fix.accuracy} pathOptions={{ color, weight: 1, fillColor: color, fillOpacity: 0.12 }} interactive={false} />
          <CircleMarker center={[fix.lat, fix.lng]} radius={7} pathOptions={{ color: '#ffffff', weight: 2.5, fillColor: color, fillOpacity: 1 }} interactive={false} />
        </>
      )}
    </>
  )
}
