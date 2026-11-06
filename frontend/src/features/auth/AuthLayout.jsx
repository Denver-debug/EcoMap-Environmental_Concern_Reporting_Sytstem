import clsx from 'clsx'
import { ArrowLeft, ArrowRight, BadgeCheck, EyeOff, LogIn, MapPin, ShieldCheck, Sprout, UserPlus } from 'lucide-react'
import { Suspense } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { Button } from '../../components/ui/Button'
import { AppearanceMenu } from '../../components/layout/AppearanceMenu'
import { BrandDetails, Logo } from '../../components/ui/brand'
import { Spinner } from '../../components/ui/feedback'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { useSettings } from '../../hooks/useSettings'

/** What the sliding panel says beside each form: an invitation to the other one. */
const PANEL = {
  login: {
    icon: MapPin,
    eyebrow: 'New to {name}?',
    lead: 'Spot it. Pin it.',
    accent: 'Watch it get fixed.',
    text: 'Report environmental concerns to your MENRO office and follow every step to resolution.',
    action: { to: '/register', label: 'Create an account' },
  },
  register: {
    icon: Sprout,
    eyebrow: 'Already a member?',
    lead: 'Local action.',
    accent: 'Visible progress.',
    text: 'Sign in to follow how your MENRO office responds to your reports and see which missions are open near you.',
    action: { to: '/login', label: 'Sign in' },
  },
  // Password recovery, email verification, and finishing a Google sign-up.
  account: {
    icon: ShieldCheck,
    eyebrow: 'Your {name} account',
    lead: 'Your reports,',
    accent: 'safely yours.',
    text: 'Only you and authorized MENRO personnel can see who reported a concern. Public maps never show it.',
    action: null,
  },
}

const TRUST = [
  { icon: EyeOff, label: 'Private by default' },
  { icon: ShieldCheck, label: 'Verified by MENRO' },
  { icon: BadgeCheck, label: 'Points only when verified' },
]

const TABS = [
  { to: '/login', label: 'Sign in', icon: LogIn },
  { to: '/register', label: 'Join {name}', icon: UserPlus },
]

/** Shared timing for the form and panel trading places. */
const SLIDE = 'transition-transform duration-[650ms] ease-[cubic-bezier(0.55,0,0.2,1)]'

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

/** Rolling hills along the bottom edge; they stretch to any width without growing taller. */
function Hills({ className }) {
  return (
    <svg viewBox="0 0 1440 320" preserveAspectRatio="none" className={className}>
      <path d="M0 196 C220 136 420 150 640 184 S1080 128 1440 164 V320 H0Z" fill="#fff" opacity="0.1" />
      <path d="M0 252 C260 206 520 214 780 236 S1220 206 1440 222 V320 H0Z" fill="#fff" opacity="0.14" />
      <path d="M560 320 C760 262 980 256 1180 276 S1380 270 1440 268 V320Z" fill="#fff" opacity="0.12" />
    </svg>
  )
}

/** Topographic rings, as on a survey map. */
function Contours({ className }) {
  return (
    <svg viewBox="0 0 400 400" fill="none" stroke="currentColor" strokeWidth="1.2" className={className}>
      {[40, 72, 104, 136, 168, 200].map((radius, index) => (
        <ellipse key={radius} cx="200" cy="200" rx={radius * 1.15} ry={radius} transform={`rotate(${index * 7 - 18} 200 200)`} />
      ))}
    </svg>
  )
}

/** Drifting light and hills across the whole page, each at its own depth. */
function Backdrop() {
  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10">
      <div className="parallax absolute -top-40 right-[8%] size-[34rem] [--depth:-30px]">
        <div className="size-full animate-float-slow rounded-full bg-sun-300/25 blur-3xl" />
      </div>
      <div className="parallax absolute top-1/4 -left-48 size-[30rem] [--depth:22px]">
        <div className="size-full animate-float rounded-full bg-brand-300/25 blur-3xl" />
      </div>
      <div className="parallax absolute -right-24 bottom-0 size-[28rem] rounded-full bg-water-300/30 blur-3xl [--depth:-14px]" />
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.14)_1px,transparent_0)] bg-[size:22px_22px] [mask-image:linear-gradient(to_bottom,black,transparent_60%)]" />
      <Hills className="absolute inset-x-0 bottom-0 h-40 w-full sm:h-56 lg:h-72" />
    </div>
  )
}

/** Sign in / Join switch for phones and tablets; the pill slides between the two routes. */
function AuthTabs({ mode, search, className }) {
  const { branding } = useSettings()
  return (
    <nav aria-label="Account access" className={clsx('relative grid grid-cols-2 rounded-2xl bg-canvas p-1 ring-1 ring-line ring-inset', className)}>
      <span
        aria-hidden="true"
        className={clsx(
          'absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-xl bg-surface shadow-[0_6px_16px_-8px_rgb(6_61_51/0.4)] ring-1 ring-line transition-transform duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)]',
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
          {tab.label.replace('{name}', branding.short_name)}
        </NavLink>
      ))}
    </nav>
  )
}

/**
 * The coloured half of the desktop card. It slides across to cover the form
 * being left behind and invites the visitor to the other one.
 */
function SlidePanel({ mode, search }) {
  const { branding } = useSettings()
  const copy = PANEL[mode]
  const eyebrow = copy.eyebrow.replace('{name}', branding.short_name)

  return (
    <aside
      aria-label={eyebrow}
      className={clsx('relative z-10 hidden p-2 lg:col-start-2 lg:row-start-1 lg:block', SLIDE, mode === 'register' && '-translate-x-full')}
    >
      <div className="surface-hero flex h-full flex-col rounded-[1.4rem] p-9">
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10">
          <div className="absolute -top-20 -left-16 size-64 animate-float-slow rounded-full bg-sun-300/30 blur-3xl" />
          <div className="parallax absolute -right-40 -bottom-44 size-[28rem] [--depth:-14px]">
            <Contours className="size-full animate-spin-slow text-white opacity-20" />
          </div>
        </div>

        <div className="my-auto">
          <div key={mode} className="animate-swap-in">
            <span className="relative inline-flex size-12 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/30 backdrop-blur-sm">
              <span aria-hidden="true" className="absolute inset-0 animate-ping-soft rounded-2xl bg-white/15" />
              <copy.icon aria-hidden="true" className="relative size-6 text-sun-200" />
            </span>
            <p className="mt-6 text-sm font-semibold text-sun-200">{eyebrow}</p>
            <h2 className="mt-1.5 text-3xl leading-tight font-extrabold tracking-tight text-white">
              {copy.lead} <span className="block">{copy.accent}</span>
            </h2>
            <p className="mt-3 max-w-xs text-sm leading-6 text-white/90">{copy.text}</p>
          </div>
          {/* Not keyed, so keyboard focus stays on it after switching. */}
          {copy.action && (
            <Button to={{ pathname: copy.action.to, search }} variant="white" size="lg" iconRight={ArrowRight} className="mt-7">
              <span key={mode} className="animate-swap-in">
                {copy.action.label}
              </span>
            </Button>
          )}
        </div>

        <ul className="mt-8 flex flex-wrap gap-x-4 gap-y-1.5 text-xs font-medium text-white/90">
          {TRUST.map((item) => (
            <li key={item.label} className="inline-flex items-center gap-1.5">
              <item.icon aria-hidden="true" className="size-3.5 text-sun-200" />
              {item.label}
            </li>
          ))}
        </ul>
      </div>
    </aside>
  )
}

/**
 * Sign-in and registration in one card. On desktop the form and a coloured
 * panel trade places when switching between the two; phones and tablets
 * show the form alone under a tab switch. Other account pages (password
 * recovery, email verification, finishing sign-up) use the same card
 * without the switch.
 */
export function AuthLayout() {
  const { pathname, search } = useLocation()
  const { branding } = useSettings()
  const mode = pathname.startsWith('/register') ? 'register' : pathname.startsWith('/login') ? 'login' : 'account'
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')

  const scene = trackPointer(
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
    <div {...scene} className="surface-hero min-h-dvh">
      <Backdrop />

      <div className="mx-auto flex min-h-dvh w-full max-w-6xl flex-col px-4 sm:px-6 lg:px-8">
        <header className="flex items-center justify-between gap-3 py-4">
          <Link to="/" className="group rounded-lg" aria-label={`${branding.name} home`}>
            <Logo tone="light" showTagline="sm" slot="login_logo" />
          </Link>
          <div className="flex items-center gap-1">
            <AppearanceMenu tone="light" />
            <Link
              to="/"
              className="group/back inline-flex min-h-10 items-center gap-1.5 rounded-xl px-3 text-sm font-semibold whitespace-nowrap text-white/90 ring-1 ring-white/20 transition-colors ring-inset hover:bg-white/15 hover:text-white"
            >
              <ArrowLeft aria-hidden="true" className="size-4 transition-transform group-hover/back:-translate-x-0.5" />
              Back to home
            </Link>
          </div>
        </header>

        <div className="grid flex-1 place-items-center py-2 lg:py-4">
          <div
            {...card}
            className="spotlight w-full max-w-md animate-page-in rounded-[2rem] shadow-[0_40px_80px_-32px_rgb(3_43_36/0.65)] lg:max-w-4xl"
          >
            <div className="palette-theme grid overflow-hidden rounded-[calc(2rem-1px)] bg-surface text-ink lg:min-h-[35rem] lg:grid-cols-2">
              <main className={clsx('min-w-0 p-5 sm:p-8 lg:col-start-1 lg:row-start-1 lg:flex lg:flex-col lg:justify-center lg:px-10', SLIDE, mode === 'register' && 'lg:translate-x-full')}>
                {mode !== 'account' && <AuthTabs mode={mode} search={search} className="mb-6 lg:hidden" />}
                <div key={mode} className={clsx(mode === 'register' ? 'animate-step-forward' : 'animate-step-back', 'lg:animate-swap-in')}>
                  {/* Account pages other than sign-in and registration load on demand. */}
                  <Suspense fallback={<div className="flex justify-center py-16"><Spinner /></div>}>
                    <Outlet />
                  </Suspense>
                </div>
              </main>
              <SlidePanel mode={mode} search={search} />
            </div>
          </div>
        </div>

        <footer className="space-y-3 py-4">
          <p className="mx-auto w-fit max-w-full rounded-xl bg-forest-950/30 px-3 py-2 text-center text-xs text-white/90 backdrop-blur-sm">
            {branding.name} is not an emergency dispatch service. For emergencies, contact local emergency hotlines.
          </p>
          <BrandDetails tone="light" className="mx-auto w-fit max-w-full text-center [&>div]:justify-center [&>p]:justify-center" />
        </footer>
      </div>
    </div>
  )
}
