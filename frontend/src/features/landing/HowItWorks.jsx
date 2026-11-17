import clsx from 'clsx'
import { ArrowRight, BadgeCheck, Camera, Check, Coins, Leaf, PartyPopper, ShieldCheck, Sparkles, Trash2, Truck } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { LogoMark } from '../../components/ui/brand'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { useSettings } from '../../hooks/useSettings'

const STEP_DURATION = 5500

const STEPS = [
  {
    icon: Camera,
    title: 'Spot it and report it',
    text: 'Take a photo, drop a pin where it is, and pick a category. It takes about a minute from any phone.',
    chip: 'bg-coral-100 text-coral-600',
    bar: 'bg-coral-400',
  },
  {
    icon: ShieldCheck,
    title: 'MENRO verifies',
    text: 'Your municipal environment office checks the photo and location. Verified reports earn you EcoPoints.',
    chip: 'bg-sun-100 text-sun-700',
    bar: 'bg-sun-400',
  },
  {
    icon: Truck,
    title: 'A team responds',
    text: 'Field staff are assigned and post updates as the work happens, so you are never left guessing.',
    chip: 'bg-water-100 text-water-600',
    bar: 'bg-water-400',
  },
  {
    icon: PartyPopper,
    title: 'Resolved, with proof',
    text: 'See the completion photos and the whole journey from your report to a cleaner spot.',
    chip: 'bg-brand-100 text-brand-700',
    bar: 'bg-brand-400',
  },
]

function Journey({ items }) {
  return (
    <ol className="space-y-2.5">
      {items.map((item, index) => (
        <li key={item.label} className="flex animate-slide-up items-center gap-2" style={{ animationDelay: `${150 + index * 180}ms`, animationFillMode: 'both' }}>
          <span
            className={clsx(
              'inline-flex size-5 shrink-0 items-center justify-center rounded-full',
              item.live ? 'bg-attention-100 text-attention-600' : 'bg-brand-100 text-brand-700',
            )}
          >
            {item.live ? <span className="size-2 animate-pulse rounded-full bg-attention-500" /> : <Check className="size-3" />}
          </span>
          <span className="min-w-0 flex-1">
            <span className="block text-[11px] leading-4 font-semibold text-ink">{item.label}</span>
            {item.detail && <span className="block text-[10px] leading-3.5 text-muted">{item.detail}</span>}
          </span>
          {item.time && <span className="tabular text-[10px] text-faint">{item.time}</span>}
        </li>
      ))}
    </ol>
  )
}

function ReportScreen() {
  const categories = [
    ['trash-2', 'Illegal Dumping'],
    ['flame', 'Waste Burning'],
    ['droplets', 'Water Pollution'],
    ['waves', 'Coastal Pollution'],
  ]

  return (
    <div className="space-y-3">
      <div>
        <p className="font-display text-base font-bold text-ink">Report a concern</p>
        <p className="text-[10px] text-muted">Brgy. Maligaya · Gloria</p>
      </div>
      <div className="grid grid-cols-2 gap-1.5">
        {categories.map(([icon, name], index) => (
          <span
            key={name}
            className={clsx(
              'flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-[10px] leading-3 font-semibold',
              index === 0 ? 'bg-brand-50 text-brand-800 ring-2 ring-brand-400' : 'bg-surface text-ink-soft ring-1 ring-line',
            )}
          >
            <DynamicIcon name={icon} className="size-3.5 shrink-0" />
            {name}
          </span>
        ))}
      </div>
      <div className="relative h-24 overflow-hidden rounded-xl bg-gradient-to-br from-brand-50 to-brand-100 ring-1 ring-line">
        <span className="absolute inset-y-0 right-0 w-1/4 bg-gradient-to-br from-water-100 to-lagoon-100" />
        <span className="absolute top-1/2 left-0 h-1.5 w-3/4 -rotate-6 bg-surface" />
        <span className="absolute top-5 left-[42%] animate-drop-pin text-coral-500 [animation-delay:300ms]">
          <svg viewBox="0 0 34 42" className="h-7 w-6 drop-shadow">
            <path d="M17 1C8.2 1 1 8 1 16.8 1 28.5 17 41 17 41s16-12.5 16-24.2C33 8 25.8 1 17 1Z" fill="currentColor" stroke="#fff" strokeWidth="3" />
            <circle cx="17" cy="16" r="6" fill="#fff" />
          </svg>
        </span>
      </div>
      <div className="flex gap-1.5">
        <span className="inline-flex size-12 items-center justify-center rounded-lg bg-gradient-to-br from-[#c9b28a] to-[#8f7a55] text-white/90">
          <Trash2 className="size-4" />
        </span>
        <span className="inline-flex size-12 items-center justify-center rounded-lg border-2 border-dashed border-line-strong text-faint">
          <Camera className="size-4" />
        </span>
      </div>
      <span className="flex items-center justify-center gap-1.5 rounded-lg bg-primary py-2 text-[11px] font-semibold text-on-primary shadow-[var(--shadow-glow)]">
        Submit concern <ArrowRight className="size-3.5" />
      </span>
    </div>
  )
}

function VerifyScreen() {
  return (
    <div className="space-y-3">
      <div className="rounded-xl bg-surface p-3 ring-1 ring-line">
        <div className="flex items-center justify-between">
          <span className="font-mono text-[10px] text-muted">ECO-2026-0124</span>
          <span className="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-800 ring-1 ring-brand-200">Verified</span>
        </div>
        <p className="mt-1 font-display text-sm font-bold text-ink">Illegal Dumping</p>
        <p className="text-[10px] text-muted">Roadside drainage · Brgy. Maligaya</p>
      </div>
      <div className="rounded-xl bg-surface p-3 ring-1 ring-line">
        <p className="mb-2 text-[11px] font-bold text-ink">Report journey</p>
        <Journey
          items={[
            { label: 'Submitted', time: '8:42 AM' },
            { label: 'Under Verification', time: '9:05 AM' },
            { label: 'Verified', detail: 'Photo and pin checked', time: '10:15 AM' },
          ]}
        />
      </div>
      <div className="surface-sun flex animate-pop-in items-center gap-2 rounded-xl p-3 shadow-[var(--shadow-raised)] [animation-delay:800ms] [animation-fill-mode:both]">
        <span className="inline-flex size-8 items-center justify-center rounded-full bg-surface/70 text-sun-700">
          <Coins className="size-4" />
        </span>
        <span>
          <span className="block font-display text-sm font-extrabold text-ink">+25 EcoPoints</span>
          <span className="block text-[10px] text-sun-900">Credited once on verification</span>
        </span>
      </div>
    </div>
  )
}

function RespondScreen() {
  return (
    <div className="space-y-3">
      <div className="rounded-xl bg-surface p-3 ring-1 ring-line">
        <div className="flex items-center gap-2">
          <span className="inline-flex size-8 items-center justify-center rounded-full bg-water-100 text-water-600">
            <Truck className="size-4" />
          </span>
          <span className="min-w-0 flex-1">
            <span className="block text-[11px] font-bold text-ink">MENRO field team</span>
            <span className="block text-[10px] text-muted">Assigned to your report</span>
          </span>
          <span className="rounded-full bg-attention-50 px-2 py-0.5 text-[10px] font-semibold text-attention-700 ring-1 ring-attention-100">In Progress</span>
        </div>
        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-canvas">
          <span className="block h-full w-2/3 origin-left animate-grow-x rounded-full bg-gradient-to-r from-water-400 to-lagoon-400" />
        </div>
      </div>
      <div className="rounded-xl bg-surface p-3 ring-1 ring-line">
        <p className="mb-2 text-[11px] font-bold text-ink">Latest updates</p>
        <Journey
          items={[
            { label: 'Assigned', detail: 'Cleanup crew scheduled', time: '10:30 AM' },
            { label: 'Site inspected', detail: 'Collection arranged with barangay', time: '9:00 AM' },
            { label: 'Crew on site', detail: 'Clearing the drainage now', live: true },
          ]}
        />
      </div>
    </div>
  )
}

function ResolveScreen() {
  return (
    <div className="space-y-3">
      <div className="grid grid-cols-2 gap-1.5">
        <span className="relative flex h-24 items-center justify-center gap-1 rounded-xl bg-gradient-to-br from-[#c9b28a] to-[#8f7a55] text-white/85">
          <Trash2 className="size-4" />
          <Trash2 className="size-3 rotate-12" />
          <span className="absolute bottom-1.5 left-1.5 rounded-full bg-black/35 px-1.5 text-[9px] font-semibold text-white">Before</span>
        </span>
        <span className="relative flex h-24 animate-pop-in items-center justify-center gap-1 rounded-xl bg-gradient-to-br from-brand-200 to-lagoon-300 text-brand-800 [animation-delay:300ms] [animation-fill-mode:both]">
          <Leaf className="size-5" />
          <Sparkles className="size-3.5" />
          <span className="absolute bottom-1.5 left-1.5 rounded-full bg-surface/80 px-1.5 text-[9px] font-semibold text-brand-800">After</span>
        </span>
      </div>
      <div className="rounded-xl bg-surface p-3 ring-1 ring-line">
        <div className="flex items-center justify-between">
          <p className="font-display text-sm font-bold text-ink">Resolution</p>
          <span className="rounded-full bg-brand-100 px-2 py-0.5 text-[10px] font-semibold text-brand-800 ring-1 ring-brand-200">Resolved</span>
        </div>
        <p className="mt-1 text-[10px] leading-4 text-ink-soft">Waste collected for proper disposal; drainage cleared and flowing.</p>
      </div>
      <div className="flex animate-pop-in items-center gap-2 rounded-xl bg-gradient-to-br from-sun-50 to-surface p-3 ring-1 ring-sun-200 [animation-delay:700ms] [animation-fill-mode:both]">
        <span className="inline-flex size-9 items-center justify-center rounded-full bg-gradient-to-br from-sun-200 to-sun-400 text-sun-900 shadow-sm">
          <BadgeCheck className="size-4.5" />
        </span>
        <span>
          <span className="block text-[10px] font-semibold text-sun-800">Badge earned</span>
          <span className="block text-[11px] font-bold text-ink">First Verified Report</span>
        </span>
      </div>
    </div>
  )
}

const SCREENS = [ReportScreen, VerifyScreen, RespondScreen, ResolveScreen]

/**
 * The report lifecycle as four steps with a phone preview. Steps advance on
 * their own while on screen (paused on hover or focus, off for reduced
 * motion); each step is also a button.
 */
export function HowItWorks() {
  const { branding } = useSettings()
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
  const root = useRef(null)
  const [active, setActive] = useState(0)
  const [paused, setPaused] = useState(false)
  const [onScreen, setOnScreen] = useState(false)
  const Screen = SCREENS[active]

  useEffect(() => {
    const node = root.current
    if (!node || typeof IntersectionObserver === 'undefined') return undefined
    const observer = new IntersectionObserver(([entry]) => setOnScreen(entry.isIntersecting), { threshold: 0.3 })
    observer.observe(node)
    return () => observer.disconnect()
  }, [])

  return (
    <div
      ref={root}
      className="grid grid-cols-1 items-center gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.85fr)] lg:gap-16"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <ol className="space-y-3">
        {STEPS.map((step, index) => {
          const selected = index === active
          return (
            <li key={step.title}>
              <button
                type="button"
                onClick={() => setActive(index)}
                aria-pressed={selected}
                className={clsx(
                  'group relative w-full overflow-hidden rounded-2xl border p-4 text-left transition-all duration-300 sm:p-5',
                  selected ? 'border-transparent bg-surface shadow-[var(--shadow-raised)]' : 'border-line bg-surface/50 hover:border-brand-200 hover:bg-surface',
                )}
              >
                <span className="flex items-start gap-4">
                  <span
                    className={clsx(
                      'inline-flex size-11 shrink-0 items-center justify-center rounded-xl transition-transform duration-300',
                      step.chip,
                      selected ? 'scale-110 -rotate-6' : 'group-hover:scale-105',
                    )}
                  >
                    <step.icon aria-hidden="true" className="size-5" />
                  </span>
                  <span className="min-w-0">
                    <span className="block text-xs font-bold tracking-wide text-faint uppercase">Step {index + 1}</span>
                    <span className="block font-display text-lg font-bold text-ink">{step.title}</span>
                    <span className={clsx('grid transition-[grid-template-rows] duration-300', selected ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]')}>
                      <span className="overflow-hidden">
                        <span className="block pt-1 text-sm leading-6 text-muted">{step.text}</span>
                      </span>
                    </span>
                  </span>
                </span>
                {selected && !reducedMotion && (
                  <span aria-hidden="true" className="absolute inset-x-0 bottom-0 h-1 bg-line/60">
                    <span
                      key={active}
                      onAnimationEnd={() => setActive((current) => (current + 1) % STEPS.length)}
                      className={clsx('block h-full origin-left animate-grow-x', step.bar)}
                      style={{ animationDuration: `${STEP_DURATION}ms`, animationTimingFunction: 'linear', animationPlayState: paused || !onScreen ? 'paused' : 'running' }}
                    />
                  </span>
                )}
              </button>
            </li>
          )
        })}
      </ol>

      <div aria-hidden="true" className="relative mx-auto w-full max-w-[17.5rem]">
        <div className="absolute -inset-4 -z-10 rounded-[3rem] bg-gradient-to-br sm:-inset-8 from-brand-200/70 via-lagoon-100/70 to-sun-200/70 blur-2xl" />
        <div className="rounded-[2.6rem] bg-nav-deep p-2.5 shadow-[0_40px_80px_-30px_rgb(6_61_51/0.6)]">
          <div className="relative h-[31rem] overflow-hidden rounded-[2.1rem] bg-canvas">
            <div className="absolute top-2 left-1/2 z-10 h-5 w-24 -translate-x-1/2 rounded-full bg-nav-deep" />
            <div className="flex items-center justify-between px-5 pt-2.5 text-[10px] font-semibold text-ink">
              <span>9:41</span>
              <span className="tabular">100%</span>
            </div>
            <div className="mt-3 flex items-center gap-1.5 border-b border-line bg-surface px-4 py-2.5">
              <LogoMark className="size-5" />
              <span className="truncate font-display text-sm font-extrabold text-forest-900">
                {branding.short_name === 'EcoMap' ? (
                  <>
                    Eco<span className="text-brand-600">Map</span>
                  </>
                ) : (
                  branding.short_name
                )}
              </span>
            </div>
            <div key={active} className="animate-slide-up p-4">
              <Screen />
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
