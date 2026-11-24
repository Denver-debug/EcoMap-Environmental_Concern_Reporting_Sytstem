import clsx from 'clsx'
import {
  Award,
  Bell,
  Building2,
  CalendarDays,
  ChartColumn,
  ClipboardCheck,
  ClipboardList,
  Coins,
  Flag,
  Gift,
  Globe,
  Images,
  Landmark,
  LayoutDashboard,
  Lock,
  Medal,
  Menu,
  PanelLeftClose,
  PanelLeftOpen,
  ScrollText,
  Settings,
  ShieldCheck,
  SlidersHorizontal,
  Users,
  Wrench,
  X,
} from 'lucide-react'
import { Suspense, useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useMatches } from 'react-router'
import { StaffMunicipalityProvider } from '../../app/StaffMunicipalityProvider'
import { useAuth } from '../../hooks/useAuth'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useWalkthrough } from '../../hooks/useWalkthrough'
import { formatDate } from '../../lib/format'
import { BrandDetails, Logo } from '../ui/brand'
import { PageLoader } from '../ui/feedback'
import { AnnouncementBanner } from './AnnouncementBanner'
import { AppearanceMenu } from './AppearanceMenu'
import { areaLinks } from './areaLinks'
import { NotificationBell } from './NotificationBell'
import { UserMenu } from './UserMenu'
import { VerifyEmailBanner } from './VerifyEmailBanner'
import { Walkthrough } from './Walkthrough'
import { walkthroughSteps } from './walkthroughSteps'

// `tour` names the walkthrough step that points at the link.
const NAVIGATION = {
  menro: [
    { to: '/menro', label: 'Overview', icon: LayoutDashboard, end: true },
    { to: '/menro/concerns', label: 'Concern management', icon: ClipboardList, tour: 'concerns' },
    { to: '/menro/verification', label: 'Verification queue', icon: ClipboardCheck, ability: 'manage_office', tour: 'verification' },
    { to: '/menro/response', label: 'Response & resolution', icon: Wrench, tour: 'response' },
    { to: '/menro/analytics', label: 'GIS & analytics', icon: ChartColumn, ability: 'view_analytics', tour: 'analytics' },
    { to: '/menro/municipality', label: 'Municipality & barangays', icon: Building2, ability: 'manage_office' },
    { to: '/menro/challenges', label: 'Challenge management', icon: Flag, ability: 'manage_challenges' },
    { to: '/menro/events', label: 'Eco events', icon: CalendarDays, tour: 'events' },
    { to: '/menro/rewards', label: 'Rewards', icon: Gift },
    { to: '/menro/gallery', label: 'Gallery review', icon: Images },
    { to: '/menro/participation', label: 'Participation', icon: Medal, ability: 'manage_office' },
    { to: '/menro/notifications', label: 'Notifications', icon: Bell },
    { to: '/menro/account', label: 'Account settings', icon: Settings },
  ],
  admin: [
    { to: '/admin', label: 'Platform overview', icon: LayoutDashboard, end: true },
    { to: '/admin/municipalities', label: 'Municipalities & offices', icon: Landmark, tour: 'municipalities' },
    { to: '/admin/users', label: 'Users & roles', icon: Users, tour: 'users' },
    { to: '/admin/catalog', label: 'Categories & badges', icon: Award, tour: 'catalog' },
    { to: '/admin/points', label: 'EcoPoints rules', icon: Coins },
    { to: '/admin/challenges', label: 'Challenges', icon: Flag },
    { to: '/admin/events', label: 'Eco events', icon: CalendarDays },
    { to: '/admin/rewards', label: 'Rewards', icon: Gift },
    { to: '/admin/gallery', label: 'Gallery review', icon: Images },
    { to: '/admin/district', label: 'Municipality comparison', icon: Globe },
    { to: '/admin/audit', label: 'Audit log', icon: ScrollText, tour: 'audit' },
    { to: '/admin/settings', label: 'System settings', icon: SlidersHorizontal, tour: 'settings' },
    { to: '/menro', label: 'MENRO workspace', icon: ClipboardList, tour: 'workspace' },
    { to: '/admin/notifications', label: 'Notifications', icon: Bell },
    { to: '/admin/account', label: 'Account settings', icon: Settings },
  ],
  district: [
    { to: '/district', label: 'District overview', icon: Globe, end: true, tour: 'overview' },
    { to: '/district/analytics', label: 'GIS & analytics', icon: ChartColumn, tour: 'analytics' },
    { to: '/district/notifications', label: 'Notifications', icon: Bell },
    { to: '/district/account', label: 'Account settings', icon: Settings },
  ],
}

const AREA_TITLES = { menro: 'MENRO workspace', admin: 'Platform administration', district: 'District overview' }

const SIDEBAR_KEY = 'ecomap.staffSidebar'

function readSidebarOpen() {
  try {
    return window.localStorage.getItem(SIDEBAR_KEY) !== 'collapsed'
  } catch {
    return true
  }
}

function writeSidebarOpen(open) {
  try {
    if (open) window.localStorage.removeItem(SIDEBAR_KEY)
    else window.localStorage.setItem(SIDEBAR_KEY, 'collapsed')
  } catch {
    // Storage may be unavailable (private mode); the choice simply resets.
  }
}

function ScopeSummary({ area }) {
  const { user } = useAuth()
  const { municipality, municipalities } = useStaffMunicipality()

  if (area === 'admin') {
    return (
      <div className="rounded-xl bg-white/10 px-3 py-3 ring-1 ring-white/10">
        <p className="text-sm font-semibold text-white">System administration</p>
        <p className="mt-0.5 text-xs text-white/70">All municipalities and offices</p>
      </div>
    )
  }

  const office = user?.roles?.find((role) => role.office?.municipality_id === municipality?.id)?.office?.name

  return (
    <div className="rounded-xl bg-white/10 px-3 py-3 ring-1 ring-white/10">
      <p className="truncate text-sm font-semibold text-white">{office ?? (municipality ? `MENRO ${municipality.name}` : 'No municipality')}</p>
      <p className="mt-1 flex items-center gap-1.5 text-xs text-white/75">
        <Lock aria-hidden="true" className="size-3.5 shrink-0" />
        {municipalities.length > 1 ? `${municipalities.length} authorized municipalities` : 'Assigned municipality only'}
      </p>
    </div>
  )
}

function SidebarContent({ area, onNavigate }) {
  const { user, can } = useAuth()
  const items = NAVIGATION[area].filter((item) => !item.ability || can(item.ability))

  return (
    <div className="relative isolate flex h-full flex-col gap-5 overflow-y-auto px-4 py-5">
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
        <div className="absolute -bottom-24 -left-16 size-64 rounded-full bg-lagoon-400/20 blur-3xl" />
        <div className="absolute -top-20 -right-20 size-48 rounded-full bg-sun-300/15 blur-3xl" />
      </div>
      <div className="group px-1">
        <Logo tone="light" slot="sidebar_logo" />
      </div>
      <ScopeSummary area={area} />
      <nav aria-label={AREA_TITLES[area]} className="flex-1">
        <ul className="space-y-1">
          {items.map((item) => (
            <li key={item.to}>
              <NavLink
                to={item.to}
                end={item.end}
                onClick={onNavigate}
                data-tour={item.tour}
                className={({ isActive }) =>
                  clsx(
                    'group flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-all duration-200',
                    isActive
                      ? 'bg-surface font-semibold text-forest-900 shadow-[0_8px_20px_-12px_rgb(0_0_0/0.5)]'
                      : 'text-white/80 hover:translate-x-0.5 hover:bg-white/10 hover:text-white',
                  )
                }
              >
                {({ isActive }) => (
                  <>
                    <item.icon
                      aria-hidden="true"
                      className={clsx('size-4.5 shrink-0 transition-transform duration-200 group-hover:scale-110', isActive ? 'text-brand-600' : 'text-brand-200')}
                    />
                    <span className="min-w-0 truncate">{item.label}</span>
                  </>
                )}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      <BrandDetails tone="light" className="relative px-1" />
      <p className="relative px-1 text-xs leading-5 text-white/65">
        Signed in as {user?.name}. Access is limited to your assigned jurisdiction.
      </p>
    </div>
  )
}

function MunicipalitySwitcher() {
  const { municipality, municipalities, select } = useStaffMunicipality()

  if (!municipality) return null

  if (municipalities.length <= 1) {
    return (
      <p data-tour="municipality" className="hidden items-center gap-1.5 text-sm text-muted sm:flex">
        <Lock aria-hidden="true" className="size-3.5" />
        Locked to {municipality.name}
      </p>
    )
  }

  return (
    <label data-tour="municipality" className="flex min-w-0 items-center gap-2 text-sm">
      <span className="sr-only">Municipality</span>
      <Lock aria-hidden="true" className="hidden size-3.5 text-muted sm:block" />
      <select
        value={municipality.id}
        onChange={(event) => select(event.target.value)}
        className="h-9 max-w-[11rem] min-w-0 truncate rounded-lg border border-line-strong bg-surface px-2 text-sm font-medium focus:border-brand-500 focus:ring-3 focus:ring-brand-100 focus:outline-none sm:max-w-[14rem]"
      >
        {municipalities.map((item) => (
          <option key={item.id} value={item.id}>
            {item.name}
            {item.is_demo ? ' (demo)' : ''}
            {item.is_active ? '' : ' (not onboarded)'}
          </option>
        ))}
      </select>
    </label>
  )
}

// Lets a system administrator jump between the platform console and the
// MENRO workspace without opening the account menu.
function AreaSwitch({ area }) {
  const { user } = useAuth()
  const abilities = user?.abilities ?? {}
  if (!abilities.manage_platform || !abilities.access_menro) return null

  const target = {
    admin: { to: '/menro', label: 'MENRO workspace', icon: ClipboardList },
    menro: { to: '/admin', label: 'Admin platform', icon: ShieldCheck },
  }[area]
  if (!target) return null

  return (
    <Link
      to={target.to}
      title={`Switch to ${target.label}`}
      className="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl border border-line-strong bg-surface px-2.5 text-sm font-medium text-ink-soft transition-colors hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700"
    >
      <target.icon aria-hidden="true" className="size-4 shrink-0 text-brand-600" />
      <span className="hidden sm:inline">{target.label}</span>
      <span className="sr-only sm:hidden">Switch to {target.label}</span>
    </Link>
  )
}

function StaffShell({ area }) {
  const { user } = useAuth()
  const location = useLocation()
  // Pages that are one full-size map (route handle `fullBleed`) fill the
  // space below the header instead of scrolling inside a padded column.
  const fullBleed = useMatches().some((match) => match.handle?.fullBleed)
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [sidebarOpen, setSidebarOpen] = useState(readSidebarOpen)
  // Full-size map pages keep the sidebar out of the way; the header button
  // opens it as an overlay drawer there instead.
  const docked = sidebarOpen && !fullBleed
  const walkthrough = useWalkthrough(area)

  useEffect(() => {
    if (!drawerOpen) return undefined
    const onKey = (event) => event.key === 'Escape' && setDrawerOpen(false)
    document.addEventListener('keydown', onKey)
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = ''
    }
  }, [drawerOpen])

  const notificationsPath = `/${area}/notifications`

  const toggleDesktopNav = () => {
    if (fullBleed) {
      setDrawerOpen(true)
      return
    }
    writeSidebarOpen(!sidebarOpen)
    setSidebarOpen(!sidebarOpen)
  }

  return (
    <div className={clsx(docked && 'lg:pl-64', 'print:block print:h-auto print:min-h-0 print:pl-0', fullBleed ? 'flex h-dvh flex-col' : 'min-h-dvh')}>
      <a href="#main" className="sr-only z-[1300] rounded-lg bg-surface px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        Skip to content
      </a>

      <aside
        className={clsx(
          'palette-light fixed inset-y-0 left-0 z-[1001] hidden w-64 overflow-hidden bg-gradient-to-b from-nav via-nav to-nav-raised print:hidden',
          docked && 'lg:block',
        )}
      >
        <SidebarContent area={area} />
      </aside>

      {drawerOpen && (
        <div className="fixed inset-0 z-[1200]" role="dialog" aria-modal="true" aria-label="Navigation">
          <button type="button" className="absolute inset-0 animate-fade-in bg-nav-deep/60 backdrop-blur-[2px]" aria-label="Close navigation" onClick={() => setDrawerOpen(false)} />
          <div className="palette-light absolute inset-y-0 left-0 w-[min(18rem,85vw)] animate-slide-up overflow-hidden bg-gradient-to-b from-nav via-nav to-nav-raised shadow-[var(--shadow-raised)]">
            <button
              type="button"
              onClick={() => setDrawerOpen(false)}
              className="absolute top-4 right-3 z-10 inline-flex size-10 items-center justify-center rounded-lg text-white/80 hover:bg-white/10"
              aria-label="Close navigation"
            >
              <X aria-hidden="true" className="size-5" />
            </button>
            <SidebarContent area={area} onNavigate={() => setDrawerOpen(false)} />
          </div>
        </div>
      )}

      <header className="sticky top-0 z-[1000] shrink-0 border-b border-line bg-surface/90 backdrop-blur-md print:hidden">
        <div aria-hidden="true" className="h-[3px] bg-gradient-to-r from-brand-500 via-lagoon-400 to-sun-400" />
        <div className="flex h-16 items-center gap-2 px-3 sm:px-6 lg:px-8">
          <button
            type="button"
            onClick={() => setDrawerOpen(true)}
            data-tour="staff-menu"
            className="inline-flex size-10 items-center justify-center rounded-xl text-ink-soft hover:bg-brand-50 lg:hidden"
            aria-label="Open navigation"
            aria-expanded={drawerOpen}
          >
            <Menu aria-hidden="true" className="size-5" />
          </button>
          <button
            type="button"
            onClick={toggleDesktopNav}
            data-tour={docked ? undefined : 'staff-menu'}
            className="hidden size-10 items-center justify-center rounded-xl text-ink-soft hover:bg-brand-50 lg:inline-flex"
            aria-label={docked ? 'Collapse navigation' : 'Open navigation'}
            aria-expanded={docked || drawerOpen}
            title={docked ? 'Collapse navigation' : 'Open navigation'}
          >
            {docked ? <PanelLeftClose aria-hidden="true" className="size-5" /> : <PanelLeftOpen aria-hidden="true" className="size-5" />}
          </button>
          <div className="flex min-w-0 flex-1 items-center gap-3">
            <p className={clsx('hidden truncate text-sm font-semibold text-ink sm:block', docked && 'lg:hidden')}>{AREA_TITLES[area]}</p>
            <MunicipalitySwitcher />
          </div>
          <AreaSwitch area={area} />
          <span className="hidden text-sm text-muted xl:inline">{formatDate(new Date())}</span>
          <AppearanceMenu />
          <NotificationBell to={notificationsPath} />
          <UserMenu links={areaLinks(user, area)} onStartTour={walkthrough.start} />
        </div>
      </header>

      <div className="shrink-0 print:hidden">
        <AnnouncementBanner />
        <VerifyEmailBanner />
      </div>

      <main
        id="main"
        className={clsx(
          'w-full print:max-w-none print:p-0',
          fullBleed ? 'relative min-h-[22rem] flex-1' : 'mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-6 lg:px-8',
        )}
      >
        <Suspense fallback={<PageLoader />}>
          <div key={location.pathname} className={clsx('animate-page-in', fullBleed && 'h-full print:h-auto')}>
            <Outlet />
          </div>
        </Suspense>
      </main>

      {walkthrough.open && <Walkthrough steps={walkthroughSteps(area)} onClose={walkthrough.close} />}
    </div>
  )
}

export function StaffLayout({ area }) {
  return (
    <StaffMunicipalityProvider source={area === 'district' ? 'analytics' : 'staff'}>
      <StaffShell area={area} />
    </StaffMunicipalityProvider>
  )
}
