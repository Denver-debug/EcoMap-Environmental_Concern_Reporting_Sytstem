import clsx from 'clsx'
import { CirclePlus, House, Images, Map as MapIcon, PawPrint, Plus, Sparkles, UserRound } from 'lucide-react'
import { Suspense } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { useSettings } from '../../hooks/useSettings'
import { useWalkthrough } from '../../hooks/useWalkthrough'
import { PetCompanion } from '../../features/pets/PetCompanion'
import { Logo } from '../ui/brand'
import { PageLoader } from '../ui/feedback'
import { AnnouncementBanner } from './AnnouncementBanner'
import { AppearanceMenu } from './AppearanceMenu'
import { areaLinks } from './areaLinks'
import { NotificationBell } from './NotificationBell'
import { UserMenu } from './UserMenu'
import { VerifyEmailBanner } from './VerifyEmailBanner'
import { Walkthrough } from './Walkthrough'
import { walkthroughSteps } from './walkthroughSteps'

// `tour` names the walkthrough step that points at the link. On phones the
// gallery takes the profile's place; the profile stays in the account menu.
const NAV = [
  { to: '/app', label: 'Home', icon: House, end: true },
  { to: '/app/map', label: 'Map', icon: MapIcon, tour: 'map' },
  { to: '/app/report', label: 'Report', icon: Plus, primary: true, tour: 'report' },
  { to: '/app/gallery', label: 'Gallery', icon: Images, gallery: true, tour: 'gallery' },
  { to: '/app/missions', label: 'Missions', icon: Sparkles, missions: true, tour: 'missions' },
  { to: '/app/profile', label: 'Profile', icon: UserRound, profile: true },
]

const DESKTOP_NAV = [
  { to: '/app', label: 'Home', end: true },
  { to: '/app/map', label: 'Map', tour: 'map' },
  { to: '/app/events', label: 'Events', events: true, tour: 'events' },
  { to: '/app/reports', label: 'My reports', tour: 'my-reports' },
  { to: '/app/missions', label: 'Missions', missions: true, tour: 'missions' },
  { to: '/app/rewards', label: 'Rewards', rewards: true },
  { to: '/app/gallery', label: 'Gallery', gallery: true, tour: 'gallery' },
  { to: '/app/profile', label: 'Profile' },
]

/**
 * Community shell: top bar with navigation on laptops and desktops, and a
 * thumb-friendly bottom navigation on phones and tablets.
 */
export function CommunityLayout() {
  const { user } = useAuth()
  const location = useLocation()
  const { branding, features } = useSettings()
  // Missions holds challenges, the leaderboard, and badges; hidden when all are off.
  const showMissions = features.challenges || features.gamification
  const nav = NAV.filter((item) => (!item.missions || showMissions) && (!item.gallery || features.gallery) && (!item.profile || !features.gallery))
  const desktopNav = DESKTOP_NAV.filter((item) => (!item.missions || showMissions) && (!item.events || features.events) && (!item.rewards || features.gamification) && (!item.gallery || features.gallery))
  const walkthrough = useWalkthrough('community')
  // The eco pet lives on EcoPoints, so it needs both switches.
  const menuLinks = [...(features.gamification && features.pets ? [{ to: '/app/pet', label: 'My eco pet', icon: PawPrint }] : []), ...areaLinks(user, 'community')]

  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#main" className="sr-only z-[1300] rounded-lg bg-surface px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        Skip to content
      </a>

      <header className="sticky top-0 z-[1000] border-b border-line bg-surface/90 backdrop-blur-md supports-[backdrop-filter]:bg-surface/80">
        <div aria-hidden="true" className="h-[3px] bg-gradient-to-r from-brand-500 via-lagoon-400 to-sun-400" />
        <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4 sm:px-6">
          <Link to="/app" className="group min-w-0 rounded-lg" aria-label={`${branding.name} home`}>
            <Logo />
          </Link>

          <nav aria-label="Main" className="ml-6 hidden flex-1 items-center gap-1 lg:flex">
            {desktopNav.map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.end}
                data-tour={item.tour}
                className={({ isActive }) =>
                  clsx(
                    'relative rounded-xl px-3 py-2 text-sm font-semibold transition-colors duration-200',
                    isActive ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200 ring-inset' : 'text-ink-soft hover:bg-brand-50/70 hover:text-ink',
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
              data-tour="report"
              className="group/report hidden min-h-10 items-center gap-2 rounded-xl bg-gradient-to-r from-primary to-primary-alt px-3.5 text-sm font-semibold text-on-primary shadow-[var(--shadow-glow)] transition-transform duration-150 hover:-translate-y-px active:translate-y-0 lg:inline-flex"
            >
              <CirclePlus aria-hidden="true" className="size-4 transition-transform duration-300 group-hover/report:rotate-90" />
              Report concern
            </Link>
            <AppearanceMenu />
            <NotificationBell to="/app/notifications" />
            <UserMenu links={menuLinks} showDetails={false} onStartTour={walkthrough.start} />
          </div>
        </div>
      </header>

      <AnnouncementBanner />
      <VerifyEmailBanner />

      <main id="main" className="mx-auto w-full max-w-6xl flex-1 px-4 pt-5 pb-28 sm:px-6 lg:pb-12">
        <Suspense fallback={<PageLoader />}>
          <div key={location.pathname} className="animate-page-in">
            <Outlet />
          </div>
        </Suspense>
      </main>

      <nav
        aria-label="Main"
        className="safe-bottom fixed inset-x-0 bottom-0 z-[1000] border-t border-line bg-surface/95 shadow-[0_-8px_24px_-18px_rgb(6_61_51/0.35)] backdrop-blur-md lg:hidden"
      >
        <ul className={clsx('mx-auto grid max-w-md', nav.length === 5 ? 'grid-cols-5' : 'grid-cols-4')}>
          {nav.map((item) => (
            <li key={item.to}>
              <NavLink
                to={item.to}
                end={item.end}
                data-tour={item.tour}
                className={({ isActive }) =>
                  clsx(
                    'group flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-semibold transition-colors',
                    isActive ? 'text-brand-700' : 'text-muted hover:text-ink',
                  )
                }
              >
                {({ isActive }) =>
                  item.primary ? (
                    <>
                      <span
                        className={clsx(
                          '-mt-7 inline-flex size-13 items-center justify-center rounded-full bg-gradient-to-br from-primary to-primary-alt text-on-primary shadow-[var(--shadow-glow)] ring-4 ring-surface transition-transform duration-200 group-hover:scale-105 group-active:scale-95',
                          isActive && 'scale-105',
                        )}
                      >
                        <item.icon aria-hidden="true" className="size-6 stroke-[2.5] transition-transform duration-300 group-hover:rotate-90" />
                      </span>
                      {item.label}
                    </>
                  ) : (
                    <>
                      <span
                        className={clsx(
                          'inline-flex h-7 w-12 items-center justify-center rounded-full transition-colors duration-200',
                          isActive ? 'bg-brand-100' : 'group-hover:bg-brand-50',
                        )}
                      >
                        <item.icon aria-hidden="true" className={clsx('size-5.5 transition-transform duration-200', isActive && 'scale-110 stroke-[2.25]')} />
                      </span>
                      {item.label}
                    </>
                  )
                }
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>

      <PetCompanion />

      {walkthrough.open && <Walkthrough steps={walkthroughSteps('community', { branding })} onClose={walkthrough.close} />}
    </div>
  )
}
