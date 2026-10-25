import clsx from 'clsx'
import { BadgeCheck, BellRing, Camera, Check, CircleCheck, Coins, Sparkles, Trash2, Truck } from 'lucide-react'
import { useEffect, useState } from 'react'
import { AnimatedNumber } from '../../components/ui/AnimatedNumber'
import { useMediaQuery } from '../../hooks/useMediaQuery'

const STAGES = [
  { label: 'Reported', icon: Camera, title: 'Photo and pin sent', note: 'The report joins the MENRO verification queue.', alert: 'Report received' },
  { label: 'Verified', icon: BadgeCheck, title: 'Verified by MENRO', note: 'The concern is confirmed and EcoPoints are credited.', alert: 'Report verified' },
  { label: 'Assigned', icon: Truck, title: 'Field team assigned', note: 'MENRO staff are scheduled to respond on site.', alert: 'Team on the way' },
  { label: 'Resolved', icon: CircleCheck, title: 'Resolved with evidence', note: 'Before and after photos close the report.', alert: 'Concern resolved' },
]

const BALANCE = 120
const REWARD = 25

/** Report photo that turns from the problem into the cleaned-up site. */
function Snapshot({ resolved }) {
  return (
    <span className="relative inline-flex size-12 shrink-0 overflow-hidden rounded-xl shadow-sm">
      <span
        className={clsx(
          'absolute inset-0 flex items-center justify-center bg-gradient-to-br from-coral-300 to-sun-300 text-coral-600 transition-opacity duration-700',
          resolved && 'opacity-0',
        )}
      >
        <Trash2 aria-hidden="true" className="size-5" />
      </span>
      <span
        className={clsx(
          'absolute inset-0 flex items-center justify-center bg-gradient-to-br from-brand-300 to-lagoon-300 text-brand-800 transition-opacity duration-700',
          !resolved && 'opacity-0',
        )}
      >
        <Sparkles aria-hidden="true" className="size-5" />
      </span>
      <span className="absolute inset-x-0 bottom-0 bg-forest-950/55 text-center text-[9px] leading-4 font-bold tracking-wide text-white uppercase">
        {resolved ? 'After' : 'Before'}
      </span>
    </span>
  )
}

/**
 * Illustrative report journey for the sign-in panel. Stages advance on
 * their own until the visitor hovers, focuses, or picks one. Layers drift
 * with the panel's pointer parallax.
 */
export function JourneyShowcase({ className }) {
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
  const [step, setStep] = useState(0)
  const [paused, setPaused] = useState(false)

  useEffect(() => {
    if (paused || reducedMotion) return undefined
    const last = step === STAGES.length - 1
    const timer = setTimeout(() => setStep(last ? 0 : step + 1), last ? 3600 : 2400)
    return () => clearTimeout(timer)
  }, [step, paused, reducedMotion])

  const stage = STAGES[step]

  return (
    <div
      className={clsx('relative', className)}
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <div aria-hidden="true" className="parallax absolute -top-8 -right-2 z-10 [--depth:-18px] xl:-right-10">
        <div className="flex animate-float items-center gap-2 rounded-2xl bg-white py-2 pr-3 pl-2 shadow-[var(--shadow-raised)] ring-1 ring-sun-200">
          <span className="inline-flex size-9 items-center justify-center rounded-full bg-gradient-to-br from-sun-200 to-sun-400 text-sun-900">
            <Coins className="size-4.5" />
          </span>
          <span className="leading-tight">
            <span className="block text-[11px] font-medium text-muted">EcoPoints</span>
            <span className="tabular block font-display text-lg font-extrabold text-sun-900">
              <AnimatedNumber value={step >= 1 ? BALANCE + REWARD : BALANCE} />
            </span>
          </span>
          {step === 1 && <span className="animate-pop-in rounded-full bg-brand-600 px-1.5 py-0.5 text-[11px] font-bold text-white">+{REWARD}</span>}
        </div>
      </div>

      <div aria-hidden="true" className="parallax absolute -bottom-7 -left-2 z-10 [--depth:16px] xl:-left-10">
        <div className="flex animate-float-slow items-center gap-2 rounded-2xl bg-white py-2 pr-3 pl-2 shadow-[var(--shadow-raised)] ring-1 ring-brand-200">
          <span className="inline-flex size-9 items-center justify-center rounded-full bg-brand-100 text-brand-600">
            <BellRing key={step} className="size-4.5 animate-wiggle" />
          </span>
          <span className="leading-tight">
            <span key={step} className="block animate-fade-in text-sm font-bold text-ink">
              {stage.alert}
            </span>
            <span className="block text-[11px] text-muted">Notified at every step</span>
          </span>
        </div>
      </div>

      <div className="parallax relative rounded-[1.5rem] bg-white p-4 text-ink shadow-[0_30px_60px_-30px_rgb(3_43_36/0.7)] ring-1 ring-white/50 [--depth:6px] sm:p-5">
        <div className="flex items-center gap-3">
          <Snapshot resolved={step === STAGES.length - 1} />
          <div className="min-w-0 flex-1">
            <p className="font-semibold">Illegal Dumping</p>
            <p className="truncate text-xs text-muted">Brgy. Maligaya · Roadside drainage</p>
          </div>
          <span className="shrink-0 rounded-full bg-canvas px-2 py-0.5 text-[11px] font-semibold text-muted ring-1 ring-line">Example</span>
        </div>

        <div role="group" aria-label="Example report journey" className="relative mt-5 grid grid-cols-4">
          <span aria-hidden="true" className="absolute top-[22px] right-[12.5%] left-[12.5%] h-1 -translate-y-1/2 rounded-full bg-line" />
          <span
            aria-hidden="true"
            className="absolute top-[22px] left-[12.5%] h-1 -translate-y-1/2 rounded-full bg-gradient-to-r from-brand-400 to-lagoon-400 transition-[width] duration-700 ease-out"
            style={{ width: `${(step / (STAGES.length - 1)) * 75}%` }}
          />
          {STAGES.map((item, index) => {
            const reached = index <= step

            return (
              <button
                key={item.label}
                type="button"
                onClick={() => setStep(index)}
                aria-pressed={index === step}
                className="group relative flex flex-col items-center gap-1.5 rounded-xl py-0.5"
              >
                <span
                  className={clsx(
                    'relative inline-flex size-10 items-center justify-center rounded-full transition-[background-color,color,box-shadow,transform] duration-500 group-hover:scale-110',
                    reached
                      ? 'bg-gradient-to-br from-brand-500 to-lagoon-500 text-white shadow-[var(--shadow-glow)]'
                      : 'bg-white text-faint ring-2 ring-line group-hover:text-brand-600 group-hover:ring-brand-200',
                  )}
                >
                  {index === step && <span aria-hidden="true" className="absolute inset-0 animate-ping-soft rounded-full bg-brand-400/40" />}
                  {index < step ? <Check aria-hidden="true" className="relative size-4.5" strokeWidth={3} /> : <item.icon aria-hidden="true" className="relative size-4.5" />}
                </span>
                <span className={clsx('text-[11px] font-semibold transition-colors', reached ? 'text-ink' : 'text-faint')}>{item.label}</span>
              </button>
            )
          })}
        </div>

        <div className="mt-4 rounded-2xl bg-canvas-raised p-3 ring-1 ring-line">
          <div key={step} className="flex animate-slide-up items-start gap-2.5">
            <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
              <stage.icon aria-hidden="true" className="size-4" />
            </span>
            <div className="min-w-0">
              <p className="text-sm font-semibold">{stage.title}</p>
              <p className="text-xs text-muted">{stage.note}</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
