import clsx from 'clsx'
import { CirclePlus, House, Map as MapIcon, Sparkles, UserRound } from 'lucide-react'
import { Suspense } from 'react'
import { Link, NavLink, Outlet } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { Logo } from '../ui/brand'
import { PageLoader } from '../ui/feedback'
import { areaLinks } from './areaLinks'
import { NotificationBell } from './NotificationBell'
import { UserMenu } from './UserMenu'

const NAV = [
  { to: '/app', label: 'Home', icon: House, end: true },
  { to: '/app/map', label: 'Map', icon: MapIcon },
  { to: '/app/report', label: 'Report', icon: CirclePlus, primary: true },
  { to: '/app/missions', label: 'Missions', icon: Sparkles },
  { to: '/app/profile', label: 'Profile', icon: UserRound },
]

const DESKTOP_NAV = [
  { to: '/app', label: 'Home', end: true },
  { to: '/app/map', label: 'Map' },
  { to: '/app/reports', label: 'My reports' },
  { to: '/app/missions', label: 'Missions' },
  { to: '/app/profile', label: 'Profile' },
]

/**
 * Community shell: top bar with navigation on laptops and desktops, and a
 * thumb-friendly bottom navigation on phones and tablets.
 */
export function CommunityLayout() {
  const { user } = useAuth()

  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#main" className="sr-only z-[1300] rounded-lg bg-white px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        Skip to content
      </a>

      <header className="sticky top-0 z-[1000] border-b border-line bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/85">
        <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4 sm:px-6">
          <Link to="/app" className="min-w-0 rounded-lg" aria-label="EcoMap home">
            <Logo />
          </Link>

          <nav aria-label="Main" className="ml-6 hidden flex-1 items-center gap-1 lg:flex">
            {DESKTOP_NAV.map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.end}
                className={({ isActive }) =>
                  clsx(
                    'rounded-lg px-3 py-2 text-sm font-semibold transition-colors',
                    isActive ? 'bg-brand-50 text-brand-800' : 'text-ink-soft hover:bg-canvas hover:text-ink',
                  )
                }
              >
                {item.label}
              </NavLink>
            ))}
          </nav>

          <div className="ml-auto flex items-center gap-1 sm:gap-2">
            <Link
              to="/app/report"
              className="hidden min-h-10 items-center gap-2 rounded-lg bg-brand-600 px-3.5 text-sm font-semibold text-white hover:bg-brand-700 lg:inline-flex"
            >
              <CirclePlus aria-hidden="true" className="size-4" />
              Report concern
            </Link>
            <NotificationBell to="/app/notifications" />
            <UserMenu links={areaLinks(user, 'community')} showDetails={false} />
          </div>
        </div>
      </header>

      <main id="main" className="mx-auto w-full max-w-6xl flex-1 px-4 pt-5 pb-28 sm:px-6 lg:pb-12">
        <Suspense fallback={<PageLoader />}>
          <Outlet />
        </Suspense>
      </main>

      <nav
        aria-label="Main"
        className="safe-bottom fixed inset-x-0 bottom-0 z-[1000] border-t border-line bg-white/95 backdrop-blur lg:hidden"
      >
        <ul className="mx-auto grid max-w-md grid-cols-5">
          {NAV.map((item) => (
            <li key={item.to}>
              <NavLink
                to={item.to}
                end={item.end}
                className={({ isActive }) =>
                  clsx(
                    'flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-semibold transition-colors',
                    isActive ? 'text-brand-700' : 'text-muted hover:text-ink',
                  )
                }
              >
                {({ isActive }) => (
                  <>
                    <item.icon
                      aria-hidden="true"
                      className={clsx('size-6', item.primary && 'text-brand-600', isActive && 'stroke-[2.25]')}
                    />
                    {item.label}
                  </>
                )}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </div>
  )
}
