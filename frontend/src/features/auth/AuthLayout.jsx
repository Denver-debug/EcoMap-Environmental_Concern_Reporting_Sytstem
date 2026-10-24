import { ArrowLeft, BadgeCheck, MapPinned, ShieldCheck, Sparkles } from 'lucide-react'
import { Link, Outlet } from 'react-router'
import { Logo } from '../../components/ui/brand'
import { Scenery } from '../../components/ui/Scenery'

const POINTS = [
  { icon: MapPinned, title: 'Report with a pin and a photo', text: 'Mark the exact spot so your MENRO team can find it.' },
  { icon: ShieldCheck, title: 'Follow every step', text: 'See verification, assignment, response, and resolution.' },
  { icon: Sparkles, title: 'Earn EcoPoints fairly', text: 'Points are credited once MENRO verifies your report.' },
]

export function AuthLayout() {
  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
      <aside className="surface-hero hidden px-10 py-12 lg:flex lg:flex-col lg:justify-between">
        <Scenery sun={false} className="absolute inset-x-0 bottom-0 -z-10 h-56 w-full" />

        <Link to="/" className="group self-start rounded-lg" aria-label="EcoMap home">
          <Logo tone="light" />
        </Link>

        <div className="relative max-w-md">
          <span
            aria-hidden="true"
            className="absolute -top-16 right-0 inline-flex animate-float items-center gap-1.5 rounded-full bg-sun-300 px-3 py-1.5 text-xs font-bold text-sun-900 shadow-[0_10px_24px_-12px_rgb(0_0_0/0.5)]"
          >
            <BadgeCheck className="size-4" />
            Verified · +25 EcoPoints
          </span>
          <h2 className="text-4xl leading-tight font-extrabold tracking-tight text-white">
            Local action. <span className="text-sun-200">Visible progress.</span>
          </h2>
          <p className="mt-3 text-white/90">
            EcoMap connects residents with their Municipal Environment and Natural Resources Office to report, respond to, and
            resolve environmental concerns.
          </p>
          <ul className="mt-8 space-y-3">
            {POINTS.map((point) => (
              <li
                key={point.title}
                className="flex gap-3 rounded-2xl bg-white/10 p-3 ring-1 ring-white/15 backdrop-blur-sm transition-[transform,background-color] duration-200 hover:translate-x-1 hover:bg-white/15"
              >
                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-brand-600 shadow-sm">
                  <point.icon aria-hidden="true" className="size-5" />
                </span>
                <span>
                  <span className="block font-semibold text-white">{point.title}</span>
                  <span className="block text-sm text-white/85">{point.text}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>

        <p className="self-start rounded-xl bg-forest-950/30 px-3 py-2 text-xs text-white/90 backdrop-blur-sm">
          EcoMap is not an emergency dispatch service. For emergencies, contact local emergency hotlines.
        </p>
      </aside>

      <main className="flex flex-col px-4 py-6 sm:px-8">
        <div className="flex items-center justify-between gap-3">
          <Link to="/" className="group rounded-lg lg:hidden" aria-label="EcoMap home">
            <Logo />
          </Link>
          <Link
            to="/"
            className="group/back ml-auto inline-flex min-h-10 items-center gap-1.5 rounded-xl px-2.5 text-sm font-semibold text-ink-soft transition-colors hover:bg-brand-50 hover:text-brand-700"
          >
            <ArrowLeft aria-hidden="true" className="size-4 transition-transform group-hover/back:-translate-x-0.5" />
            Back to home
          </Link>
        </div>
        <div className="flex flex-1 items-center justify-center py-8">
          <div className="w-full max-w-md animate-page-in">
            <div className="card p-5 shadow-[var(--shadow-raised)] sm:p-8">
              <Outlet />
            </div>
          </div>
        </div>
      </main>
    </div>
  )
}
