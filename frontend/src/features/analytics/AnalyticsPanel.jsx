import clsx from 'clsx'
import {
  ArrowDownRight,
  ArrowUpRight,
  ChartColumn,
  ChevronRight,
  CircleCheck,
  ClipboardList,
  Coins,
  Crosshair,
  Download,
  Flag,
  Flame,
  Hourglass,
  Landmark,
  LayoutDashboard,
  LoaderCircle,
  MapPinned,
  Maximize2,
  Medal,
  Minimize2,
  Minus,
  Printer,
  Repeat,
  SlidersHorizontal,
  Tag,
  Timer,
  TrendingUp,
  UserCheck,
  Users,
  X,
} from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { Link } from 'react-router'
import { Delta } from '../../components/charts/Delta'
import { StatusBreakdown } from '../../components/charts/StatusBreakdown'
import { TrendChart } from '../../components/charts/TrendChart'
import { RiskHotspots } from '../../components/map/RiskHotspots'
import { AnimatedNumber } from '../../components/ui/AnimatedNumber'
import { Button, IconButton } from '../../components/ui/Button'
import { DemoBanner, ErrorState, Skeleton } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { periodDays, resolutionRate } from '../../lib/analyticsMap'
import { formatDate, formatDuration, formatNumber, formatPercent, pluralize } from '../../lib/format'

const PERIODS = [
  { value: '30', label: 'Last 30 days' },
  { value: '90', label: 'Last 90 days' },
  { value: '180', label: 'Last 6 months' },
  { value: '365', label: 'Last 12 months' },
  { value: 'custom', label: 'Custom range' },
]

const TABS = [
  { value: 'overview', label: 'Overview', icon: LayoutDashboard },
  { value: 'trends', label: 'Trends', icon: TrendingUp },
  { value: 'places', label: 'Places', icon: MapPinned },
  { value: 'community', label: 'Community', icon: Users },
]

const ACCENTS = {
  water: 'bg-water-50 text-water-600',
  brand: 'bg-brand-50 text-brand-600',
  sun: 'bg-sun-100 text-sun-700',
  coral: 'bg-coral-50 text-coral-600',
}

const DATE_INPUT = 'mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink'

/**
 * Change against the previous period for values that are not plain counts
 * (durations, rates). `better` is 'up' or 'down'; the direction is spelled
 * out, so the colour is never the only signal.
 */
function Change({ current, previous, better, format, threshold = 0 }) {
  if (current === null || current === undefined || previous === null || previous === undefined) {
    return <span className="text-xs text-faint">No earlier figure</span>
  }

  const change = current - previous
  const direction = Math.abs(change) <= threshold ? 'flat' : change > 0 ? 'up' : 'down'
  const Icon = direction === 'up' ? ArrowUpRight : direction === 'down' ? ArrowDownRight : Minus
  const tone = direction === 'flat' ? 'text-muted' : direction === better ? 'text-success-700' : 'text-attention-700'

  return (
    <span className={clsx('inline-flex items-center gap-1 text-xs font-semibold', tone)}>
      <Icon aria-hidden="true" className="size-3.5 shrink-0" />
      <span className="tabular">{direction === 'flat' ? 'No change' : `${change > 0 ? '+' : '−'}${format(Math.abs(change))}`}</span>
    </span>
  )
}

function Kpi({ label, value, icon: Icon, accent = 'brand', children }) {
  return (
    <div className="min-w-0 rounded-xl bg-canvas-raised p-3 ring-1 ring-line">
      <div className="flex items-start justify-between gap-2">
        <p className="min-w-0 text-xs leading-4 font-medium text-muted">{label}</p>
        <span className={clsx('inline-flex size-7 shrink-0 items-center justify-center rounded-lg', ACCENTS[accent])}>
          <Icon aria-hidden="true" className="size-3.5" />
        </span>
      </div>
      <p className="tabular mt-1.5 font-display text-2xl leading-none font-bold tracking-tight text-ink">
        <AnimatedNumber value={value} />
      </p>
      <div className="mt-1.5 min-h-4 leading-4">{children}</div>
    </div>
  )
}

function SectionTitle({ children, as: Tag = 'h3' }) {
  return <Tag className="mb-2 text-xs font-bold tracking-wide text-faint uppercase">{children}</Tag>
}

/**
 * Ranked rows with a bar each. Selectable rows are buttons that narrow the
 * page (pressed while that filter is on); the first `limit` show until the
 * list is expanded.
 */
function RankList({ items, label, activeKey, onSelect, emptyText, limit = 8 }) {
  const [showAll, setShowAll] = useState(false)

  if (!items.length) return <p className="text-sm text-muted">{emptyText}</p>

  const max = Math.max(1, ...items.map((item) => item.count))
  const shown = showAll ? items : items.slice(0, limit)

  return (
    <div>
      <ul aria-label={label} className="space-y-0.5">
        {shown.map((item, index) => {
          const active = activeKey !== '' && activeKey !== null && activeKey !== undefined && String(item.key) === String(activeKey)
          const body = (
            <>
              <span className="w-4 shrink-0 pt-0.5 text-center text-[11px] font-bold text-faint tabular-nums">{index + 1}</span>
              <span className="min-w-0 flex-1">
                <span className="flex items-baseline justify-between gap-2">
                  <span className={clsx('truncate text-sm', active ? 'font-semibold text-brand-700' : 'text-ink-soft')}>{item.label}</span>
                  <span className="tabular shrink-0 text-sm font-semibold text-ink">{formatNumber(item.count)}</span>
                </span>
                <span aria-hidden="true" className="mt-1 block h-1.5 overflow-hidden rounded-full bg-chart-grid/70">
                  <span className="block h-full origin-left animate-grow-x rounded-full bg-primary" style={{ width: `${item.count > 0 ? Math.max(3, (item.count / max) * 100) : 0}%` }} />
                </span>
                {item.meta && <span className="mt-0.5 block truncate text-[11px] text-faint">{item.meta}</span>}
              </span>
            </>
          )
          const rowClass = 'flex w-full items-start gap-2.5 rounded-lg px-1.5 py-1.5 text-left'

          return (
            <li key={item.key}>
              {item.selectable && onSelect ? (
                <button
                  type="button"
                  aria-pressed={active}
                  title={item.hint}
                  onClick={() => onSelect(item.key)}
                  className={clsx(rowClass, 'transition-colors', active ? 'bg-brand-50 ring-1 ring-brand-200' : 'hover:bg-brand-50/70')}
                >
                  {body}
                </button>
              ) : (
                <div className={rowClass}>{body}</div>
              )}
            </li>
          )
        })}
      </ul>
      {items.length > limit && (
        <button type="button" onClick={() => setShowAll((current) => !current)} className="mt-1 min-h-8 px-1.5 text-xs font-semibold text-brand-700 hover:text-brand-800">
          {showAll ? 'Show fewer' : `Show all ${formatNumber(items.length)}`}
        </button>
      )}
    </div>
  )
}

function Highlight({ icon: Icon, title, detail, onClick, to }) {
  const className = 'group flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left ring-1 ring-line transition-colors hover:bg-brand-50/70 hover:ring-brand-200'
  const body = (
    <>
      <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700">
        <Icon aria-hidden="true" className="size-4" />
      </span>
      <span className="min-w-0 flex-1">
        <span className="block truncate text-sm font-semibold text-ink">{title}</span>
        <span className="block truncate text-xs text-muted">{detail}</span>
      </span>
      <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-faint transition-transform group-hover:translate-x-0.5 group-hover:text-brand-600" />
    </>
  )

  return (
    <li>
      {to ? (
        <Link to={to} className={className}>
          {body}
        </Link>
      ) : (
        <button type="button" onClick={onClick} className={className}>
          {body}
        </button>
      )}
    </li>
  )
}

function OverviewSection({ data, filters, actions, canManage }) {
  const { totals, previous } = data
  const rate = resolutionRate(totals)
  const previousRate = resolutionRate(previous?.totals)
  const days = periodDays(data.period)
  const topBarangay = data.by_barangay.find((row) => row.count > 0 && row.id !== null)
  const topCategory = data.by_category.reduce((best, row) => (row.count > (best?.count ?? 0) ? row : best), null)
  const topSpot = data.hotspots[0]
  const share = (count) => (totals.total > 0 ? formatPercent((count / totals.total) * 100) : '—')

  return (
    <div className="space-y-5">
      <div>
        <div className="grid grid-cols-2 gap-2">
          <Kpi label="Reports in period" value={formatNumber(totals.total)} icon={ClipboardList} accent="water">
            {previous && <Delta current={totals.total} previous={previous.totals.total} />}
          </Kpi>
          <Kpi label="Resolution rate" value={rate === null ? '—' : formatPercent(rate)} icon={CircleCheck}>
            <Change current={rate} previous={previousRate} better="up" format={(value) => `${Math.round(value)} pts`} threshold={0.5} />
          </Kpi>
          <Kpi label="Median time to verify" value={formatDuration(data.response_times.verification.median_hours)} icon={Timer} accent="sun">
            <Change current={data.response_times.verification.median_hours} previous={previous?.response_times.verification.median_hours} better="down" format={formatDuration} />
          </Kpi>
          <Kpi label="Median time to resolve" value={formatDuration(data.response_times.resolution.median_hours)} icon={Hourglass} accent="coral">
            <Change current={data.response_times.resolution.median_hours} previous={previous?.response_times.resolution.median_hours} better="down" format={formatDuration} />
          </Kpi>
        </div>
        <p className="mt-1.5 text-[11px] leading-4 text-faint">
          Changes compare with the {days ? pluralize(days, 'day') : 'same length of time'} before this period. {formatNumber(totals.resolved)} resolved of{' '}
          {formatNumber(totals.total - totals.rejected - totals.duplicate)} accepted reports.
        </p>
      </div>

      <div>
        <SectionTitle>Where reports stand</SectionTitle>
        <StatusBreakdown items={data.by_status} />
      </div>

      <div>
        <SectionTitle>Highlights</SectionTitle>
        <ul className="space-y-1.5">
          {canManage && totals.pending_verification > 0 && (
            <Highlight
              icon={UserCheck}
              title={`${pluralize(totals.pending_verification, 'report')} awaiting verification`}
              detail="Open the verification queue"
              to="/menro/verification"
            />
          )}
          {topBarangay && !filters.barangay_id && (
            <Highlight
              icon={Landmark}
              title={`Brgy. ${topBarangay.name} has the most reports`}
              detail={`${pluralize(topBarangay.count, 'report')} · ${share(topBarangay.count)} of the period · select to focus`}
              onClick={() => actions.setBarangay(String(topBarangay.id))}
            />
          )}
          {topCategory && !filters.category_id && (
            <Highlight
              icon={Tag}
              title={`${topCategory.name} is reported most`}
              detail={`${pluralize(topCategory.count, 'report')} · ${share(topCategory.count)} · select to filter`}
              onClick={() => actions.setCategory(String(topCategory.id))}
            />
          )}
          {topSpot && (
            <Highlight
              icon={Repeat}
              title={`Most repeated location: ${topSpot.barangay ? `Brgy. ${topSpot.barangay}` : 'unspecified barangay'}`}
              detail={`${pluralize(topSpot.count, 'verified report')} · mostly ${topSpot.top_category ?? 'mixed concerns'} · show on map`}
              onClick={() => actions.showSpot(topSpot)}
            />
          )}
          {totals.total === 0 && <li className="text-sm text-muted">No reports match this period and these filters.</li>}
        </ul>
      </div>
    </div>
  )
}

function TrendsSection({ data, filters, actions }) {
  const categories = data.by_category
    .filter((row) => row.count > 0)
    .sort((a, b) => b.count - a.count)
    .map((row) => ({
      key: row.id,
      label: row.name,
      count: row.count,
      selectable: true,
      hint: String(row.id) === filters.category_id ? 'Show every category' : `Show only ${row.name}`,
    }))

  return (
    <div className="space-y-5">
      <div>
        <SectionTitle>Monthly trend</SectionTitle>
        <TrendChart data={data.monthly} height={200} />
      </div>
      <div>
        <SectionTitle>By category</SectionTitle>
        <RankList items={categories} label="Reports by category" activeKey={filters.category_id} onSelect={(id) => actions.setCategory(String(id))} emptyText="No reports in this period." />
        {categories.length > 0 && <p className="mt-1 px-1.5 text-[11px] text-faint">Select a category to analyse it alone.</p>}
      </div>
    </div>
  )
}

function PlacesSection({ data, filters, actions, isStaff, mode, risk }) {
  const totals = data.totals
  const reporting = data.by_barangay.filter((row) => row.count > 0)
  const quiet = data.by_barangay.length - reporting.length
  const barangays = reporting.map((row) => ({
    key: row.id ?? 'none',
    label: row.id === null ? row.name : `Brgy. ${row.name}`,
    count: row.count,
    meta: `${formatNumber(row.resolved)} resolved${totals.total > 0 ? ` · ${formatPercent((row.count / totals.total) * 100)} of reports` : ''}`,
    selectable: row.id !== null,
    hint: String(row.id) === filters.barangay_id ? 'Show every barangay' : `Focus on Brgy. ${row.name}`,
  }))

  return (
    <div className="space-y-5">
      <div>
        <SectionTitle>Reports by barangay</SectionTitle>
        <RankList items={barangays} label="Reports by barangay" activeKey={filters.barangay_id} onSelect={(id) => actions.setBarangay(String(id))} emptyText="No reports in this period." />
        <p className="mt-1 px-1.5 text-[11px] text-faint">
          {barangays.length > 0 && 'Select a barangay to analyse it and zoom the map to it. '}
          {quiet > 0 && `${formatNumber(quiet)} ${quiet === 1 ? 'barangay has' : 'barangays have'} no reports in this period.`}
        </p>
      </div>

      <div>
        <SectionTitle>Recurring locations</SectionTitle>
        {data.hotspots.length ? (
          <ol className="space-y-1">
            {data.hotspots.map((spot, index) => (
              <li key={`${spot.lat}-${spot.lng}`}>
                <button
                  type="button"
                  onClick={() => actions.showSpot(spot)}
                  className="group flex w-full items-center gap-3 rounded-lg px-1.5 py-2 text-left transition-colors hover:bg-brand-50/70"
                  aria-label={`Show recurring location ${index + 1}, ${spot.barangay ? `Brgy. ${spot.barangay}` : 'unspecified barangay'}, on the map`}
                >
                  <span className="tabular inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-canvas text-xs font-bold text-muted">{index + 1}</span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-ink">{spot.barangay ? `Brgy. ${spot.barangay}` : 'Unspecified barangay'}</span>
                    <span className="block truncate text-xs text-muted">
                      Mostly {spot.top_category ?? 'mixed concerns'} · near {spot.lat.toFixed(3)}, {spot.lng.toFixed(3)}
                    </span>
                  </span>
                  <span className="tabular shrink-0 text-sm font-semibold">{formatNumber(spot.count)}</span>
                  <Crosshair aria-hidden="true" className="size-4 shrink-0 text-faint group-hover:text-brand-600" />
                </button>
              </li>
            ))}
          </ol>
        ) : (
          <p className="text-sm text-muted">No locations with repeated verified reports in this period.</p>
        )}
        <p className="mt-1 px-1.5 text-[11px] text-faint">Verified reports grouped within about 500 m. They show where concerns repeat, not their cause.</p>
      </div>

      {isStaff && mode === 'risk' && !risk.isError && risk.data?.data?.cells?.length > 0 && (
        // Brings its own "Top areas" heading.
        <RiskHotspots grid={risk.data.data} onShow={actions.showRiskCell} limit={5} className="pt-0" />
      )}

      {isStaff && !(mode === 'risk' && !risk.isError && risk.data?.data?.cells?.length > 0) && (
        <div>
          <SectionTitle>Risk areas</SectionTitle>
          {mode === 'risk' ? (
            risk.isError ? (
              <p className="text-sm text-danger-700">{risk.error.message}</p>
            ) : (
              <p className="text-sm text-muted">{risk.isFetching ? 'Scoring areas…' : 'No scored areas for this period and these filters.'}</p>
            )
          ) : (
            <button
              type="button"
              onClick={() => actions.setMode('risk')}
              className="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left ring-1 ring-line transition-colors hover:bg-brand-50/70 hover:ring-brand-200"
            >
              <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-coral-50 text-coral-600">
                <Flame aria-hidden="true" className="size-4" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="block text-sm font-semibold text-ink">Open the risk heatmap</span>
                <span className="block text-xs text-muted">Areas of about 250 m scored by open reports</span>
              </span>
              <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-faint" />
            </button>
          )}
        </div>
      )}
    </div>
  )
}

function CommunitySection({ data, canManage }) {
  const tiles = [
    ['Active challenges', data.participation.active_challenges, Flag],
    ['Participants', data.participation.participants, Users],
    ['Counted reports', data.participation.verified_contributions, Medal],
    ['EcoPoints issued', data.participation.points_issued, Coins],
  ]

  return (
    <div className="space-y-3">
      <dl className="grid grid-cols-2 gap-2">
        {tiles.map(([label, value, Icon]) => (
          <div key={label} className="rounded-xl bg-canvas-raised p-3 ring-1 ring-line">
            <dt className="flex items-center gap-1.5 text-xs text-muted">
              <Icon aria-hidden="true" className="size-3.5 text-brand-600" />
              {label}
            </dt>
            <dd className="tabular mt-1 font-display text-xl font-bold text-ink">
              <AnimatedNumber value={formatNumber(value)} />
            </dd>
          </div>
        ))}
      </dl>
      <p className="text-[11px] leading-4 text-faint">Challenges and EcoPoints in this period. Counted reports are verified reports that advanced a challenge.</p>
      {canManage && (
        <Link to="/menro/participation" className="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800">
          Participation details
          <ChevronRight aria-hidden="true" className="size-4" />
        </Link>
      )}
    </div>
  )
}

/** Segmented tabs with arrow-key movement between them. */
function PanelTabs({ value, onChange, idBase }) {
  const refs = useRef([])

  const move = (event) => {
    const index = TABS.findIndex((tab) => tab.value === value)
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? TABS.length - 1 : step ? (index + step + TABS.length) % TABS.length : null
    if (next === null) return
    event.preventDefault()
    onChange(TABS[next].value)
    refs.current[next]?.focus()
  }

  return (
    <div role="tablist" aria-label="Analytics sections" onKeyDown={move} className="grid grid-cols-4 gap-0.5 rounded-xl bg-canvas p-0.5 ring-1 ring-line">
      {TABS.map((tab, index) => {
        const selected = tab.value === value
        return (
          <button
            key={tab.value}
            ref={(node) => {
              refs.current[index] = node
            }}
            id={`${idBase}-tab-${tab.value}`}
            type="button"
            role="tab"
            aria-selected={selected}
            aria-controls={`${idBase}-panel`}
            tabIndex={selected ? 0 : -1}
            onClick={() => onChange(tab.value)}
            className={clsx(
              'inline-flex min-h-9 min-w-0 flex-col items-center justify-center gap-0.5 rounded-lg px-1 text-[11px] font-semibold transition-colors',
              selected ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink',
            )}
          >
            <tab.icon aria-hidden="true" className="size-3.5" />
            <span className="max-w-full truncate">{tab.label}</span>
          </button>
        )
      })}
    </div>
  )
}

function PanelSkeleton() {
  return (
    <div role="status" aria-label="Loading analytics" className="space-y-3">
      <div className="grid grid-cols-2 gap-2">
        {Array.from({ length: 4 }, (_, index) => (
          <Skeleton key={index} className="h-24 w-full rounded-xl" />
        ))}
      </div>
      <Skeleton className="h-28 w-full rounded-xl" />
      <Skeleton className="h-40 w-full rounded-xl" />
    </div>
  )
}

/**
 * The analytics panel floating over the map, like a map app's side panel:
 * on wider screens it sits on the left and expands into a two-column view
 * of every section; on phones it is a bottom sheet that expands upward. It
 * can be hidden to a single button that brings it back.
 */
export function AnalyticsPanel({
  ref,
  open,
  expanded,
  isWide,
  onOpen,
  onClose,
  onExpandedChange,
  municipality,
  timeZone,
  analytics,
  period,
  onPeriodChange,
  range,
  onRangeChange,
  filters,
  onFiltersChange,
  categories,
  barangays,
  filtersLabel,
  exportUrl,
  tab,
  onTabChange,
  actions,
  isStaff,
  canManage,
  mode,
  risk,
}) {
  const idBase = useId()
  const titleId = `${idBase}-title`
  const [showFilters, setShowFilters] = useState(isWide)
  const launcherRef = useRef(null)
  const closeRef = useRef(null)
  const wasOpen = useRef(open)

  // Keep keyboard focus with the control that replaced the one just used.
  useEffect(() => {
    if (wasOpen.current === open) return
    wasOpen.current = open
    if (open) closeRef.current?.focus()
    else launcherRef.current?.focus()
  }, [open])

  const data = analytics.data
  const activeFilters = [filters.category_id, filters.barangay_id].filter(Boolean).length
  const showAll = expanded && isWide

  if (!open) {
    return (
      <div ref={ref} className="pointer-events-auto order-last self-start md:order-first">
        <h1 className="sr-only">GIS & analytics</h1>
        <button
          ref={launcherRef}
          type="button"
          onClick={onOpen}
          className="inline-flex min-h-11 items-center gap-2.5 rounded-full bg-surface/95 py-1.5 pr-4 pl-1.5 text-sm font-semibold text-ink shadow-[var(--shadow-raised)] ring-1 ring-line-strong backdrop-blur-sm transition-transform hover:-translate-y-px"
          aria-label="Show analytics panel"
        >
          <span className="inline-flex size-8 items-center justify-center rounded-full bg-primary text-on-primary">
            <ChartColumn aria-hidden="true" className="size-4" />
          </span>
          Analytics
          {data && <span className="tabular rounded-full bg-canvas px-2 py-0.5 text-xs text-muted">{pluralize(data.totals.total, 'report')}</span>}
        </button>
      </div>
    )
  }

  const sections = data && {
    overview: <OverviewSection data={data} filters={filters} actions={actions} canManage={canManage} />,
    trends: <TrendsSection data={data} filters={filters} actions={actions} />,
    places: <PlacesSection data={data} filters={filters} actions={actions} isStaff={isStaff} mode={mode} risk={risk} />,
    community: <CommunitySection data={data} canManage={canManage} />,
  }

  return (
    <aside
      ref={ref}
      aria-labelledby={titleId}
      className={clsx(
        'pointer-events-auto order-last flex min-h-0 shrink-0 animate-slide-up flex-col overflow-hidden rounded-2xl bg-surface shadow-[var(--shadow-raised)] ring-1 ring-line transition-[width,height] duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)] md:order-first md:h-auto',
        expanded ? 'h-[calc(100%-3rem)] md:w-[min(46rem,calc(100%-4.5rem))]' : 'h-[46%] md:w-[23rem] lg:w-[25rem]',
      )}
    >
      <header className="shrink-0 border-b border-line px-4 pt-2 pb-3 md:pt-3">
        <div aria-hidden="true" className="mx-auto mb-2 h-1 w-10 rounded-full bg-line-strong md:hidden" />
        <div className="flex items-start gap-2">
          <div className="min-w-0 flex-1">
            <h1 id={titleId} className="truncate text-lg leading-tight font-bold tracking-tight">
              GIS & analytics
            </h1>
            <p className="mt-0.5 truncate text-xs text-muted" title={filtersLabel || undefined}>
              {municipality.name}
              {data ? ` · ${formatDate(data.period.from, timeZone)} to ${formatDate(data.period.to, timeZone)}` : ' · Loading…'}
              {filtersLabel && ` · ${filtersLabel}`}
            </p>
          </div>
          {analytics.isFetching && data && <LoaderCircle role="status" aria-label="Updating" className="mt-2 size-4 shrink-0 animate-spin text-brand-600" />}
          <IconButton
            icon={expanded ? Minimize2 : Maximize2}
            label={expanded ? 'Collapse panel' : 'Expand panel'}
            onClick={() => onExpandedChange(!expanded)}
            aria-expanded={expanded}
            className="-mt-1.5"
          />
          <IconButton ref={closeRef} icon={X} label="Hide analytics panel" onClick={onClose} className="-mt-1.5 -mr-2" />
        </div>
        <DemoBanner show={Boolean(data?.contains_demo_data)} scope={`${municipality.name} only`} className="mt-1" />
        <div className="mt-2 flex flex-wrap items-center gap-1.5">
          <Button
            variant={showFilters || activeFilters ? 'secondary' : 'ghost'}
            size="sm"
            icon={SlidersHorizontal}
            onClick={() => setShowFilters((current) => !current)}
            aria-expanded={showFilters}
            className="min-h-8"
          >
            Filters{activeFilters ? ` · ${activeFilters}` : ''}
          </Button>
          {/* Icons only on phones, so the sheet keeps room for the figures; the names stay for screen readers. */}
          <Button variant="ghost" size="sm" icon={Printer} onClick={() => window.print()} disabled={!data} className="min-h-8" title="Print report">
            <span className="max-sm:sr-only">Print report</span>
          </Button>
          {data?.can_export && (
            <Button variant="ghost" size="sm" icon={Download} href={exportUrl} className="min-h-8" title="Export CSV">
              <span className="max-sm:sr-only">Export CSV</span>
            </Button>
          )}
        </div>

        {showFilters && (
          <div className={clsx('mt-2 grid animate-fade-in grid-cols-2 gap-2', showAll && 'md:grid-cols-4')}>
            <FilterSelect label="Period" value={period} onChange={(event) => onPeriodChange(event.target.value)} options={PERIODS} />
            <FilterSelect
              label="Category"
              value={filters.category_id}
              onChange={(event) => onFiltersChange({ category_id: event.target.value })}
              options={[{ value: '', label: 'All categories' }, ...(categories ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
            />
            <FilterSelect
              label="Barangay"
              value={filters.barangay_id}
              onChange={(event) => onFiltersChange({ barangay_id: event.target.value })}
              options={[{ value: '', label: 'All barangays' }, ...(barangays ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
            />
            {period === 'custom' ? (
              <>
                <label className="min-w-0 text-xs font-medium text-muted">
                  From
                  <input type="date" value={range.from} max={range.to} onChange={(event) => onRangeChange({ ...range, from: event.target.value })} className={DATE_INPUT} />
                </label>
                <label className="min-w-0 text-xs font-medium text-muted">
                  To
                  <input type="date" value={range.to} min={range.from} onChange={(event) => onRangeChange({ ...range, to: event.target.value })} className={DATE_INPUT} />
                </label>
              </>
            ) : (
              <div className="flex items-end">
                {activeFilters > 0 && (
                  <Button variant="ghost" size="sm" icon={X} onClick={() => onFiltersChange({ category_id: '', barangay_id: '' })} className="min-h-10 w-full">
                    Clear filters
                  </Button>
                )}
              </div>
            )}
          </div>
        )}
      </header>

      <div className={clsx('min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3', analytics.isFetching && data && 'opacity-80 transition-opacity')}>
        {analytics.isError && !data ? (
          <ErrorState error={analytics.error} onRetry={analytics.refetch} title="Analytics could not be loaded" className="py-6" />
        ) : !data ? (
          <PanelSkeleton />
        ) : showAll ? (
          <div className="grid grid-cols-2 gap-x-6 gap-y-6">
            {TABS.map((item) => (
              <section key={item.value} aria-labelledby={`${idBase}-heading-${item.value}`} className="min-w-0">
                <h2 id={`${idBase}-heading-${item.value}`} className="mb-3 flex items-center gap-1.5 text-sm font-bold text-ink">
                  <item.icon aria-hidden="true" className="size-4 text-brand-600" />
                  {item.label}
                </h2>
                {sections[item.value]}
              </section>
            ))}
          </div>
        ) : (
          <>
            <PanelTabs value={tab} onChange={onTabChange} idBase={idBase} />
            <div id={`${idBase}-panel`} role="tabpanel" aria-labelledby={`${idBase}-tab-${tab}`} className="pt-4" tabIndex={0}>
              {sections[tab]}
            </div>
          </>
        )}
        {analytics.isError && data && <p className="mt-3 text-xs text-danger-700">Could not refresh: {analytics.error.message}</p>}
        {data && (
          <p className="mt-5 border-t border-line pt-3 text-[11px] leading-4 text-faint">
            Each report is counted once, under its current status. Reporter identities are never shown.
          </p>
        )}
      </div>
    </aside>
  )
}
