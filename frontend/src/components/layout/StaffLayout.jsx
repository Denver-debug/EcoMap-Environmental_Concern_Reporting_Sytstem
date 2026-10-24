import clsx from 'clsx'
import {
  Award,
  Bell,
  Building2,
  ChartColumn,
  ClipboardCheck,
  ClipboardList,
  Coins,
  Flag,
  Globe,
  Landmark,
  LayoutDashboard,
  Lock,
  Medal,
  Menu,
  ScrollText,
  Settings,
  Users,
  Wrench,
  X,
} from 'lucide-react'
import { Suspense, useEffect, useState } from 'react'
import { NavLink, Outlet } from 'react-router'
import { StaffMunicipalityProvider } from '../../app/StaffMunicipalityProvider'
import { useAuth } from '../../hooks/useAuth'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { formatDate } from '../../lib/format'
import { Logo } from '../ui/brand'
import { PageLoader } from '../ui/feedback'
import { areaLinks } from './areaLinks'
import { NotificationBell } from './NotificationBell'
import { UserMenu } from './UserMenu'

const NAVIGATION = {
  menro: [
    { to: '/menro', label: 'Overview', icon: LayoutDashboard, end: true },
    { to: '/menro/concerns', label: 'Concern management', icon: ClipboardList },
    { to: '/menro/verification', label: 'Verification queue', icon: ClipboardCheck, ability: 'manage_office' },
    { to: '/menro/response', label: 'Response & resolution', icon: Wrench },
    { to: '/menro/analytics', label: 'GIS & analytics', icon: ChartColumn, ability: 'view_analytics' },
    { to: '/menro/municipality', label: 'Municipality & barangays', icon: Building2, ability: 'manage_office' },
    { to: '/menro/challenges', label: 'Challenge management', icon: Flag, ability: 'manage_challenges' },
    { to: '/menro/participation', label: 'Participation', icon: Medal, ability: 'manage_office' },
    { to: '/menro/notifications', label: 'Notifications', icon: Bell },
    { to: '/menro/account', label: 'Account settings', icon: Settings },
  ],
  admin: [
    { to: '/admin', label: 'Platform overview', icon: LayoutDashboard, end: true },
    { to: '/admin/municipalities', label: 'Municipalities & offices', icon: Landmark },
    { to: '/admin/users', label: 'Users & roles', icon: Users },
    { to: '/admin/catalog', label: 'Categories & badges', icon: Award },
    { to: '/admin/points', label: 'EcoPoints rules', icon: Coins },
    { to: '/admin/challenges', label: 'Challenges', icon: Flag },
    { to: '/admin/district', label: 'Municipality comparison', icon: Globe },
    { to: '/admin/audit', label: 'Audit log', icon: ScrollText },
    { to: '/menro', label: 'MENRO workspace', icon: ClipboardList },
    { to: '/admin/notifications', label: 'Notifications', icon: Bell },
    { to: '/admin/account', label: 'Account settings', icon: Settings },
  ],
  district: [
    { to: '/district', label: 'District overview', icon: Globe, end: true },
    { to: '/district/analytics', label: 'GIS & analytics', icon: ChartColumn },
    { to: '/district/notifications', label: 'Notifications', icon: Bell },
    { to: '/district/account', label: 'Account settings', icon: Settings },
  ],
}

const AREA_TITLES = { menro: 'MENRO workspace', admin: 'Platform administration', district: 'District overview' }

function ScopeSummary({ area }) {
  const { user } = useAuth()
  const { municipality, municipalities } = useStaffMunicipality()

  if (area === 'admin') {
    return (
      <div className="rounded-xl bg-white/5 px-3 py-3">
        <p className="text-sm font-semibold text-white">System administration</p>
        <p className="mt-0.5 text-xs text-white/70">All municipalities and offices</p>
      </div>
    )
  }

  const office = user?.roles?.find((role) => role.office?.municipality_id === municipality?.id)?.office?.name

  return (
    <div className="rounded-xl bg-white/5 px-3 py-3">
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
    <div className="flex h-full flex-col gap-5 overflow-y-auto px-4 py-5">
      <div className="px-1">
        <Logo tone="light" />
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
                className={({ isActive }) =>
                  clsx(
                    'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium transition-colors',
                    isActive ? 'bg-forest-700 text-white' : 'text-white/80 hover:bg-white/5 hover:text-white',
                  )
                }
              >
                <item.icon aria-hidden="true" className="size-4.5 shrink-0" />
                <span className="min-w-0 truncate">{item.label}</span>
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      <p className="px-1 text-xs leading-5 text-white/60">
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
      <p className="hidden items-center gap-1.5 text-sm text-muted sm:flex">
        <Lock aria-hidden="true" className="size-3.5" />
        Locked to {municipality.name}
      </p>
    )
  }

  return (
    <label className="flex min-w-0 items-center gap-2 text-sm">
      <span className="sr-only">Municipality</span>
      <Lock aria-hidden="true" className="hidden size-3.5 text-muted sm:block" />
      <select
        value={municipality.id}
        onChange={(event) => select(event.target.value)}
        className="h-9 max-w-[11rem] min-w-0 truncate rounded-lg border border-line-strong bg-white px-2 text-sm font-medium focus:border-brand-500 focus:ring-3 focus:ring-brand-100 focus:outline-none sm:max-w-[14rem]"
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

function StaffShell({ area }) {
  const { user } = useAuth()
  const [drawerOpen, setDrawerOpen] = useState(false)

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

  return (
    <div className="min-h-dvh lg:pl-64">
      <a href="#main" className="sr-only z-[1300] rounded-lg bg-white px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        Skip to content
      </a>

      <aside className="fixed inset-y-0 left-0 z-[1001] hidden w-64 bg-forest-900 lg:block">
        <SidebarContent area={area} />
      </aside>

      {drawerOpen && (
        <div className="fixed inset-0 z-[1200] lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation">
          <button type="button" className="absolute inset-0 animate-fade-in bg-forest-950/50" aria-label="Close navigation" onClick={() => setDrawerOpen(false)} />
          <div className="absolute inset-y-0 left-0 w-[min(18rem,85vw)] animate-slide-up bg-forest-900 shadow-[var(--shadow-raised)]">
            <button
              type="button"
              onClick={() => setDrawerOpen(false)}
              className="absolute top-4 right-3 inline-flex size-10 items-center justify-center rounded-lg text-white/80 hover:bg-white/10"
              aria-label="Close navigation"
            >
              <X aria-hidden="true" className="size-5" />
            </button>
            <SidebarContent area={area} onNavigate={() => setDrawerOpen(false)} />
          </div>
        </div>
      )}

      <header className="sticky top-0 z-[1000] border-b border-line bg-white/95 backdrop-blur">
        <div className="flex h-16 items-center gap-2 px-3 sm:px-6 lg:px-8">
          <button
            type="button"
            onClick={() => setDrawerOpen(true)}
            className="inline-flex size-10 items-center justify-center rounded-lg text-ink-soft hover:bg-canvas lg:hidden"
            aria-label="Open navigation"
            aria-expanded={drawerOpen}
          >
            <Menu aria-hidden="true" className="size-5" />
          </button>
          <div className="flex min-w-0 flex-1 items-center gap-3">
            <p className="hidden truncate text-sm font-semibold text-ink sm:block lg:hidden">{AREA_TITLES[area]}</p>
            <MunicipalitySwitcher />
          </div>
          <span className="hidden text-sm text-muted xl:inline">{formatDate(new Date())}</span>
          <NotificationBell to={notificationsPath} />
          <UserMenu links={areaLinks(user, area)} />
        </div>
      </header>

      <main id="main" className="mx-auto w-full max-w-7xl px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
        <Suspense fallback={<PageLoader />}>
          <Outlet />
        </Suspense>
      </main>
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
