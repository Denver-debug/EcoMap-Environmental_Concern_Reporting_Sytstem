import { MapPinned, ShieldCheck, Sparkles } from 'lucide-react'
import { Outlet } from 'react-router'
import { Logo } from '../../components/ui/brand'

const POINTS = [
  { icon: MapPinned, title: 'Report with a pin and a photo', text: 'Mark the exact spot so your MENRO team can find it.' },
  { icon: ShieldCheck, title: 'Follow every step', text: 'See verification, assignment, response, and resolution.' },
  { icon: Sparkles, title: 'Earn EcoPoints fairly', text: 'Points are credited once MENRO verifies your report.' },
]

export function AuthLayout() {
  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
      <aside className="relative hidden overflow-hidden bg-forest-900 px-10 py-12 text-white lg:flex lg:flex-col lg:justify-between">
        <Logo tone="light" />
        <div className="max-w-md">
          <h1 className="text-3xl leading-tight font-semibold text-white">Local action. Visible progress.</h1>
          <p className="mt-3 text-white/75">
            EcoMap connects residents with their Municipal Environment and Natural Resources Office to report, respond to, and
            resolve environmental concerns.
          </p>
          <ul className="mt-8 space-y-5">
            {POINTS.map((point) => (
              <li key={point.title} className="flex gap-3">
                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/10">
                  <point.icon aria-hidden="true" className="size-5 text-brand-200" />
                </span>
                <span>
                  <span className="block font-semibold text-white">{point.title}</span>
                  <span className="block text-sm text-white/70">{point.text}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
        <p className="text-xs text-white/55">EcoMap is not an emergency dispatch service. For emergencies, contact local emergency hotlines.</p>
      </aside>

      <main className="flex flex-col px-4 py-8 sm:px-8">
        <div className="lg:hidden">
          <Logo />
        </div>
        <div className="flex flex-1 items-center justify-center py-8">
          <div className="w-full max-w-md">
            <Outlet />
          </div>
        </div>
      </main>
    </div>
  )
}
