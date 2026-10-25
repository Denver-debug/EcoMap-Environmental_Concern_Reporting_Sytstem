import clsx from 'clsx'
import { ArrowLeft, BadgeCheck, EyeOff, LogIn, ShieldCheck, UserPlus } from 'lucide-react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { Logo } from '../../components/ui/brand'
import { Scenery } from '../../components/ui/Scenery'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { JourneyShowcase } from './JourneyShowcase'

const COPY = {
  login: {
    eyebrow: 'Welcome back',
    lead: 'Local action.',
    accent: 'Visible progress.',
    text: 'Sign in to follow how your MENRO office responds to your reports, and see which missions are open near you.',
  },
  register: {
    eyebrow: 'Join your community',
    lead: 'Spot it. Pin it.',
    accent: 'Watch it get fixed.',
    text: 'Report environmental concerns to your Municipal Environment and Natural Resources Office and follow every step to resolution.',
  },
}

const TRUST = [
  { icon: EyeOff, label: 'Private by default' },
  { icon: ShieldCheck, label: 'Verified by MENRO' },
  { icon: BadgeCheck, label: 'Points only when verified' },
]

const TABS = [
  { to: '/login', label: 'Sign in', icon: LogIn },
  { to: '/register', label: 'Join EcoMap', icon: UserPlus },
]

/**
 * Pointer handlers that report the mouse position over the element as
 * fractions (0 to 1) of its size, writing styles directly instead of
 * re-rendering. Touch is ignored.
 */
function trackPointer(onMove, onLeave) {
  return {
    onPointerMove(event) {
      if (event.pointerType !== 'mouse') return
      const node = event.currentTarget
      const rect = node.getBoundingClientRect()
      onMove(node.style, (event.clientX - rect.left) / rect.width, (event.clientY - rect.top) / rect.height)
    },
    onPointerLeave(event) {
      onLeave(event.currentTarget.style)
    },
  }
}

/** Drifting light and contour lines behind the panel, each at its own depth. */
function PanelBackdrop() {
  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10">
      <div className="parallax absolute -top-32 -right-24 size-[28rem] [--depth:-30px]">
        <div className="size-full animate-float-slow rounded-full bg-sun-300/30 blur-3xl" />
      </div>
      <div className="parallax absolute top-1/3 -left-40 size-96 [--depth:22px]">
        <div className="size-full animate-float rounded-full bg-brand-300/25 blur-3xl" />
      </div>
      <div className="parallax absolute right-0 -bottom-24 size-80 rounded-full bg-water-300/30 blur-3xl [--depth:-14px]" />
      <svg
        viewBox="0 0 400 400"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.2"
        className="parallax absolute -top-16 -right-32 size-[36rem] text-white opacity-10 [--depth:10px]"
      >
        {[40, 72, 104, 136, 168, 200].map((radius, index) => (
          <ellipse key={radius} cx="200" cy="200" rx={radius * 1.15} ry={radius} transform={`rotate(${index * 7 - 18} 200 200)`} />
        ))}
      </svg>
      <Scenery sun={false} className="absolute inset-x-0 bottom-0 h-56 w-full" />
    </div>
  )
}

/** Sign in / Join switch; the pill slides between the two routes. */
function AuthTabs({ mode, search }) {
  return (
    <nav aria-label="Account access" className="relative grid grid-cols-2 rounded-2xl bg-canvas p-1 ring-1 ring-line ring-inset">
      <span
        aria-hidden="true"
        className={clsx(
          'absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-xl bg-white shadow-[0_6px_16px_-8px_rgb(6_61_51/0.4)] ring-1 ring-line transition-transform duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)]',
          mode === 'register' && 'translate-x-full',
        )}
      />
      {TABS.map((tab) => (
        <NavLink
          key={tab.to}
          to={{ pathname: tab.to, search }}
          className={({ isActive }) =>
            clsx(
              'relative inline-flex min-h-10 items-center justify-center gap-2 rounded-xl px-3 text-sm font-semibold transition-colors',
              isActive ? 'text-brand-700' : 'text-muted hover:text-ink',
            )
          }
        >
          <tab.icon aria-hidden="true" className="hidden size-4 min-[360px]:block" />
          {tab.label}
        </NavLink>
      ))}
    </nav>
  )
}

export function AuthLayout() {
  const { pathname, search } = useLocation()
  const mode = pathname.startsWith('/register') ? 'register' : 'login'
  const copy = COPY[mode]
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')

  const panel = trackPointer(
    (style, x, y) => {
      if (reducedMotion) return
      style.setProperty('--px', (x * 2 - 1).toFixed(3))
      style.setProperty('--py', (y * 2 - 1).toFixed(3))
    },
    (style) => {
      style.removeProperty('--px')
      style.removeProperty('--py')
    },
  )

  const card = trackPointer(
    (style, x, y) => {
      style.setProperty('--glow-x', `${(x * 100).toFixed(1)}%`)
      style.setProperty('--glow-y', `${(y * 100).toFixed(1)}%`)
    },
    (style) => {
      style.removeProperty('--glow-x')
      style.removeProperty('--glow-y')
    },
  )

  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
      <aside {...panel} className="surface-hero hidden px-10 py-10 lg:flex lg:flex-col xl:px-14">
        <PanelBackdrop />

        <Link to="/" className="group self-start rounded-lg" aria-label="EcoMap home">
          <Logo tone="light" />
        </Link>

        <div className="my-auto w-full max-w-lg py-12">
          <div key={mode} className="animate-slide-up">
            <p className="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1.5 text-xs font-semibold text-white ring-1 ring-white/25 backdrop-blur-sm">
              <span className="relative flex size-2">
                <span className="absolute inline-flex size-full animate-ping rounded-full bg-sun-300 opacity-75" />
                <span className="relative inline-flex size-2 rounded-full bg-sun-300" />
              </span>
              {copy.eyebrow}
            </p>
            <h2 className="mt-4 text-4xl leading-[1.08] font-extrabold tracking-tight text-white xl:text-5xl">
              {copy.lead} <span className="block text-sun-200">{copy.accent}</span>
            </h2>
            <p className="mt-4 max-w-md leading-7 text-white/90">{copy.text}</p>
          </div>

          <JourneyShowcase className="mt-14 max-w-md" />
        </div>

        <div className="space-y-4">
          <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium text-white/90">
            {TRUST.map((item) => (
              <li key={item.label} className="inline-flex items-center gap-1.5">
                <item.icon aria-hidden="true" className="size-4 text-sun-200" />
                {item.label}
              </li>
            ))}
          </ul>
          <p className="w-fit rounded-xl bg-forest-950/30 px-3 py-2 text-xs text-white/90 backdrop-blur-sm">
            EcoMap is not an emergency dispatch service. For emergencies, contact local emergency hotlines.
          </p>
        </div>
      </aside>

      <main className="relative isolate flex min-w-0 flex-col px-4 pt-5 pb-10 sm:px-8">
        <div aria-hidden="true" className="surface-hero absolute inset-x-0 top-0 -z-10 h-60 rounded-b-[2.5rem] lg:hidden">
          <Scenery sun={false} className="absolute inset-x-0 bottom-0 h-40 w-full" />
        </div>
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 hidden overflow-hidden lg:block">
          <div className="absolute -top-24 -right-24 size-96 animate-float-slow rounded-full bg-sun-200/40 blur-3xl" />
          <div className="absolute -bottom-24 -left-16 size-96 rounded-full bg-brand-200/40 blur-3xl" />
          <div className="bg-dots absolute inset-0 [mask-image:radial-gradient(ellipse_at_center,black_10%,transparent_65%)]" />
        </div>

        <div className="flex items-center justify-between gap-3">
          <Link to="/" className="group rounded-lg lg:hidden" aria-label="EcoMap home">
            <Logo tone="light" showTagline="sm" />
          </Link>
          <Link
            to="/"
            className="group/back ml-auto inline-flex min-h-10 items-center gap-1.5 rounded-xl px-2.5 text-sm font-semibold whitespace-nowrap text-white/90 transition-colors hover:bg-white/15 hover:text-white lg:text-ink-soft lg:hover:bg-brand-50 lg:hover:text-brand-700"
          >
            <ArrowLeft aria-hidden="true" className="size-4 transition-transform group-hover/back:-translate-x-0.5" />
            Back to home
          </Link>
        </div>

        <div className="flex flex-1 items-start justify-center pt-6 lg:items-center lg:py-10">
          <div className="w-full max-w-md animate-page-in">
            <div {...card} className="spotlight rounded-[1.5rem] shadow-[0_30px_60px_-28px_rgb(6_61_51/0.45)]">
              <div className="rounded-[calc(1.5rem-1px)] bg-white p-5 sm:p-8">
                <AuthTabs mode={mode} search={search} />
                <div key={mode} className="mt-7 animate-page-in">
                  <Outlet />
                </div>
              </div>
            </div>
          </div>
        </div>
      </main>
    </div>
  )
}
