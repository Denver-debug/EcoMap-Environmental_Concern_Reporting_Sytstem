import clsx from 'clsx'
import { CircleCheck, Coins, Flame, Sparkles } from 'lucide-react'
import { lazy, Suspense, useEffect, useState } from 'react'
import { StatusBadge } from '../../components/ui/Badge'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { Skeleton } from '../../components/ui/feedback'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { useSettings } from '../../hooks/useSettings'
import { MARKER_COLORS, statusLabel } from '../../lib/status'

// The live map brings in the map library, so it loads only when opened.
const loadRiskMap = () => import('./HeroRiskMap')
const HeroRiskMap = lazy(() => loadRiskMap().then((module) => ({ default: module.HeroRiskMap })))

const VIEWS = [
  { id: 'illustration', label: 'How it works', icon: Sparkles },
  { id: 'live', label: 'Live risk map', icon: Flame },
]

const JOURNEY = ['submitted', 'under_verification', 'verified', 'assigned', 'in_progress', 'resolved']

/** Sample concerns for the illustration; positions are percentages of the map. */
const PINS = [
  { id: 'dumping', icon: 'trash-2', category: 'Illegal Dumping', place: 'Brgy. Maligaya', status: 'verified', note: 'Photo and pin checked by MENRO', color: MARKER_COLORS.resolved, x: 24, y: 30 },
  { id: 'water', icon: 'droplets', category: 'Water Pollution', place: 'Brgy. Kawit', status: 'resolved', note: 'Creek cleared, with photo evidence', color: MARKER_COLORS.water, x: 52, y: 46 },
  { id: 'burning', icon: 'flame', category: 'Waste Burning', place: 'Brgy. Agos', status: 'in_progress', note: 'Field team on site', color: MARKER_COLORS.pending, x: 44, y: 62 },
  { id: 'coastal', icon: 'waves', category: 'Coastal Pollution', place: 'Brgy. Narra', status: 'assigned', note: 'Shoreline cleanup scheduled', color: MARKER_COLORS.water, x: 66, y: 76 },
  { id: 'waste', icon: 'package-x', category: 'Improper Waste Disposal', place: 'Brgy. Malubay', status: 'under_verification', note: 'MENRO is reviewing the photo', color: MARKER_COLORS.pending, x: 22, y: 72 },
]

const PLACES = [
  { name: 'Maligaya', x: 70, y: 112 },
  { name: 'Kawit', x: 222, y: 128 },
  { name: 'Agos', x: 186, y: 204 },
  { name: 'Narra', x: 222, y: 252 },
  { name: 'Malubay', x: 64, y: 238 },
]

const COAST = 'M292 0 C278 34 300 62 286 96 C272 130 296 156 282 190 C268 224 292 250 276 300'

function MapArt() {
  return (
    <svg viewBox="0 0 400 300" aria-hidden="true" className="absolute inset-0 size-full">
      <defs>
        <linearGradient id="hero-sea" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#cfe9fc" />
          <stop offset="1" stopColor="#b5ece2" />
        </linearGradient>
        <linearGradient id="hero-land" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#effbf2" />
          <stop offset="1" stopColor="#d2f3dd" />
        </linearGradient>
      </defs>
      <rect width="400" height="300" fill="url(#hero-sea)" />
      <g fill="none" stroke="#ffffff" strokeLinecap="round" strokeWidth="2" opacity="0.7">
        <path d="M316 40 q8 -5 16 0 t16 0" />
        <path d="M340 92 q8 -5 16 0 t16 0" />
        <path d="M312 150 q8 -5 16 0 t16 0" />
        <path d="M350 212 q8 -5 16 0 t16 0" />
        <path d="M306 264 q8 -5 16 0 t16 0" />
      </g>
      <path d={`${COAST} H0 V0 Z`} fill="url(#hero-land)" />
      <path d={COAST} fill="none" stroke="#fff2c2" strokeWidth="7" />
      <g fill="#a7f0cd" opacity="0.55">
        <ellipse cx="70" cy="58" rx="54" ry="26" />
        <ellipse cx="160" cy="250" rx="70" ry="30" />
        <ellipse cx="130" cy="146" rx="40" ry="18" />
      </g>
      <g fill="#6fe0ae" opacity="0.75">
        <circle cx="52" cy="52" r="6" />
        <circle cx="64" cy="46" r="7" />
        <circle cx="76" cy="54" r="5" />
        <circle cx="150" cy="246" r="6" />
        <circle cx="163" cy="240" r="7" />
        <circle cx="176" cy="250" r="5" />
        <circle cx="128" cy="140" r="5" />
        <circle cx="139" cy="146" r="6" />
      </g>
      <path d="M40 0 C60 50 120 70 150 110 S220 150 284 160" fill="none" stroke="#7cc4f4" strokeWidth="6" strokeLinecap="round" />
      <path d="M110 0 C122 80 98 160 130 300" fill="none" stroke="#ffffff" strokeWidth="6" strokeLinecap="round" />
      <path d="M0 220 C70 200 130 215 190 180 S260 110 290 80" fill="none" stroke="#ffffff" strokeWidth="8" strokeLinecap="round" />
      <path d="M0 220 C70 200 130 215 190 180 S260 110 290 80" fill="none" stroke="#ffd44d" strokeWidth="1.5" strokeDasharray="6 6" opacity="0.8" />
      <g fill="#2c4338" opacity="0.6" fontSize="9" fontWeight="600" fontFamily="Inter, sans-serif">
        {PLACES.map((place) => (
          <text key={place.name} x={place.x} y={place.y}>
            {place.name}
          </text>
        ))}
      </g>
      <text x="318" y="128" fill="#135a8f" opacity="0.55" fontSize="10" fontStyle="italic" fontFamily="Inter, sans-serif">
        Tablas Strait
      </text>
      <g transform="translate(372 272)">
        <circle r="13" fill="#ffffff" opacity="0.9" />
        <path d="M0 -8 L4 3 L0 1 L-4 3 Z" fill="#e2491f" />
        <text y="-15" textAnchor="middle" fontSize="8" fontWeight="700" fill="#2c4338" fontFamily="Inter, sans-serif">
          N
        </text>
      </g>
    </svg>
  )
}

function Pin({ pin, active, index, onSelect }) {
  return (
    <button
      type="button"
      onClick={onSelect}
      aria-pressed={active}
      aria-label={`${pin.category}, ${statusLabel(pin.status)}, ${pin.place}`}
      className="group absolute z-10 -translate-x-1/2 -translate-y-full animate-drop-pin rounded-full"
      style={{ left: `${pin.x}%`, top: `${pin.y}%`, animationDelay: `${400 + index * 140}ms` }}
    >
      {active && (
        <span
          aria-hidden="true"
          className="absolute bottom-0 left-1/2 size-5 -translate-x-1/2 translate-y-1/2 animate-ping-soft rounded-full opacity-60"
          style={{ background: pin.color }}
        />
      )}
      <span className={clsx('relative block transition-transform duration-300 group-hover:-translate-y-1', active && 'scale-120')}>
        <svg viewBox="0 0 34 42" aria-hidden="true" className="h-10 w-8 drop-shadow-[0_6px_6px_rgb(6_61_51/0.3)]">
          <path d="M17 1C8.2 1 1 8 1 16.8 1 28.5 17 41 17 41s16-12.5 16-24.2C33 8 25.8 1 17 1Z" fill={pin.color} stroke="#ffffff" strokeWidth="2.5" />
        </svg>
        <span className="absolute top-[5px] left-1/2 inline-flex size-[22px] -translate-x-1/2 items-center justify-center rounded-full bg-surface" style={{ color: pin.color }}>
          <DynamicIcon name={pin.icon} className="size-3.5" />
        </span>
      </span>
    </button>
  )
}

/** The animated illustration: sample pins and the journey of the selected one. */
function Illustration({ active, onSelect }) {
  const pin = PINS[active]
  const step = JOURNEY.indexOf(pin.status)

  return (
    <>
      <div className="relative aspect-[4/3]">
        <MapArt />
        <p className="absolute top-3 right-3 rounded-full bg-surface/85 px-2.5 py-1 text-[11px] font-semibold text-ink-soft backdrop-blur">
          Illustrative preview
        </p>
        {PINS.map((item, index) => (
          <Pin key={item.id} pin={item} index={index} active={index === active} onSelect={() => onSelect(index)} />
        ))}
      </div>

      <div className="border-t border-line bg-surface p-4">
        <div key={pin.id} className="flex animate-slide-up items-start gap-3">
          <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-xl text-white shadow-sm" style={{ background: pin.color }}>
            <DynamicIcon name={pin.icon} className="size-5" />
          </span>
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
              <p className="font-semibold text-ink">{pin.category}</p>
              <StatusBadge status={{ value: pin.status, label: statusLabel(pin.status) }} />
            </div>
            <p className="mt-0.5 truncate text-xs text-muted">
              {pin.place} · {pin.note}
            </p>
            <div className="mt-2.5 flex gap-1" aria-hidden="true">
              {JOURNEY.map((value, index) => (
                <span
                  key={value}
                  className={clsx('h-1.5 flex-1 rounded-full transition-colors duration-500', index <= step ? 'bg-gradient-to-r from-brand-400 to-lagoon-400' : 'bg-line')}
                />
              ))}
            </div>
          </div>
        </div>
      </div>
    </>
  )
}

/** Switch between the illustration and the live risk map. */
function ViewTabs({ value, onChange }) {
  return (
    <div role="tablist" aria-label="Map preview" className="flex gap-1 border-b border-line bg-surface p-1.5">
      {VIEWS.map((view) => (
        <button
          key={view.id}
          id={`hero-tab-${view.id}`}
          type="button"
          role="tab"
          aria-selected={value === view.id}
          aria-controls="hero-map-panel"
          onClick={() => onChange(view.id)}
          // Start downloading the live map as soon as the visitor shows interest.
          onPointerEnter={view.id === 'live' ? loadRiskMap : undefined}
          onFocus={view.id === 'live' ? loadRiskMap : undefined}
          className={clsx(
            'inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 rounded-xl px-3 text-xs font-semibold transition-colors sm:text-sm',
            value === view.id ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-100' : 'text-muted hover:bg-canvas hover:text-ink',
          )}
        >
          <view.icon aria-hidden="true" className="size-4" />
          {view.label}
        </button>
      ))}
    </div>
  )
}

/**
 * Illustrative map for the landing hero. Pins cycle on their own until the
 * visitor hovers, focuses, or picks one; the card below explains the pin.
 * A second tab shows the live environmental risk grid when it is enabled.
 */
export function HeroMap() {
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
  const { features } = useSettings()
  const [active, setActive] = useState(0)
  const [paused, setPaused] = useState(false)
  const [view, setView] = useState('illustration')
  const live = view === 'live' && features.public_risk_map

  useEffect(() => {
    if (paused || reducedMotion || live) return undefined
    const timer = setInterval(() => setActive((current) => (current + 1) % PINS.length), 3200)
    return () => clearInterval(timer)
  }, [paused, reducedMotion, live])

  return (
    <div
      className="relative mx-auto w-full max-w-xl animate-hero-in [animation-delay:150ms]"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      {/* Decorations for the illustration; the live map needs every pixel. */}
      <div
        aria-hidden="true"
        className={clsx(
          'absolute -left-1 z-20 animate-float rounded-2xl bg-surface px-3 py-2 shadow-[var(--shadow-raised)] ring-1 ring-sun-200 sm:-left-8',
          features.public_risk_map ? 'top-14' : '-top-5',
          live && 'hidden',
        )}
      >
        <span className="flex items-center gap-2 text-sm font-bold text-sun-900">
          <span className="inline-flex size-7 items-center justify-center rounded-full bg-gradient-to-br from-sun-200 to-sun-400">
            <Coins className="size-4" />
          </span>
          +25 EcoPoints
        </span>
        <span className="block pl-9 text-[11px] text-muted">Credited on verification</span>
      </div>

      <div
        aria-hidden="true"
        className={clsx(
          'absolute top-[38%] -right-1 z-20 hidden animate-float-slow rounded-2xl bg-surface px-3 py-2 shadow-[var(--shadow-raised)] ring-1 ring-brand-200 sm:-right-8',
          !live && 'min-[420px]:block',
        )}
      >
        <span className="flex items-center gap-2 text-sm font-bold text-brand-800">
          <span className="inline-flex size-7 items-center justify-center rounded-full bg-brand-100 text-brand-600">
            <CircleCheck className="size-4" />
          </span>
          Resolved
        </span>
        <span className="block pl-9 text-[11px] text-muted">Before &amp; after photos</span>
      </div>

      <div className="relative overflow-hidden rounded-[1.75rem] bg-surface shadow-[0_30px_60px_-30px_rgb(6_61_51/0.5)] ring-1 ring-line">
        {features.public_risk_map && <ViewTabs value={live ? 'live' : 'illustration'} onChange={setView} />}

        <div
          id="hero-map-panel"
          role={features.public_risk_map ? 'tabpanel' : undefined}
          aria-labelledby={features.public_risk_map ? `hero-tab-${live ? 'live' : 'illustration'}` : undefined}
        >
          {live ? (
            <Suspense fallback={<Skeleton className="aspect-[4/3] w-full rounded-none" />}>
              <HeroRiskMap />
            </Suspense>
          ) : (
            <Illustration active={active} onSelect={setActive} />
          )}
        </div>
      </div>
    </div>
  )
}
