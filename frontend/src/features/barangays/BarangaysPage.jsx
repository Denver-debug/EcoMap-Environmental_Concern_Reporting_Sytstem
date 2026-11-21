import { keepPreviousData, useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { CalendarCheck, ChevronRight, ClipboardCheck, Crown, Landmark, Sparkles, Trophy } from 'lucide-react'
import { Link } from 'react-router'
import { useState } from 'react'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'
import { medalTone, ordinal } from '../../lib/gallery'

const PERIODS = [
  { value: 'month', label: 'This month' },
  { value: 'year', label: 'This year' },
  { value: 'all', label: 'All time' },
]

/** What the eco score is made of, shown on every row. */
export function ScoreParts({ row, className }) {
  const parts = [
    { icon: ClipboardCheck, value: row.verified_reports, label: 'verified reports' },
    { icon: Sparkles, value: row.clean_ups, label: 'approved clean-ups' },
    { icon: CalendarCheck, value: row.event_check_ins, label: 'event check-ins' },
  ]

  return (
    <span className={clsx('flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted', className)}>
      {parts.map((part) => (
        <span key={part.label} className="inline-flex items-center gap-1" title={part.label}>
          <part.icon aria-hidden="true" className="size-3.5" />
          <span className="tabular">{formatNumber(part.value)}</span>
          <span className="sr-only">{part.label}</span>
        </span>
      ))}
    </span>
  )
}

function Podium({ rows }) {
  // Second, first, third, so the winner stands in the middle.
  const order = [rows[1], rows[0], rows[2]].filter(Boolean)
  const heights = { 1: 'h-28 sm:h-32', 2: 'h-20 sm:h-24', 3: 'h-14 sm:h-16' }

  return (
    <div className="flex items-end justify-center gap-2 sm:gap-4">
      {order.map((row) => (
        <Link key={row.barangay_id} to={`/app/barangays/${row.barangay_id}`} className="group flex w-28 min-w-0 flex-col items-center text-center sm:w-36">
          {row.rank === 1 && <Crown aria-hidden="true" className="mb-1 size-6 animate-float text-sun-500" />}
          <span className={clsx('inline-flex size-14 items-center justify-center rounded-full font-display text-lg font-extrabold shadow-[var(--shadow-raised)] ring-4 ring-surface transition-transform group-hover:-translate-y-1', medalTone(row.rank))}>
            {ordinal(row.rank)}
          </span>
          <span className="mt-2 line-clamp-2 text-sm font-semibold text-ink group-hover:text-brand-700">{row.name}</span>
          <span className="tabular text-xs text-muted">{formatNumber(row.score)} eco score</span>
          <span aria-hidden="true" className={clsx('palette-light mt-2 w-full rounded-t-xl bg-gradient-to-b from-brand-200 to-brand-400/70', heights[row.rank] ?? heights[3])} />
        </Link>
      ))}
    </div>
  )
}

/**
 * How the barangays of the municipality are doing: one point for each
 * verified report, approved clean-up, and event check-in.
 */
export function BarangaysPage() {
  useDocumentTitle('Barangays')
  const { user } = useAuth()
  const [period, setPeriod] = useState('month')

  const ranking = useQuery({
    queryKey: ['barangays', 'ranking', user?.municipality?.id, period],
    queryFn: () => api.get('/barangays', { period }).then((response) => response.data),
    placeholderData: keepPreviousData,
  })

  const rows = ranking.data?.barangays ?? []
  const ranked = rows.filter((row) => row.score > 0)
  const podium = ranked.slice(0, 3)

  return (
    <div className="space-y-5">
      <PageHeader title="Barangays" subtitle={`${ranking.data?.municipality?.name ?? user?.municipality?.name ?? ''} · Which barangay is caring for the environment most?`} />

      <Tabs tabs={PERIODS} value={period} onChange={setPeriod} label="Period" />

      {ranking.isLoading ? (
        <SkeletonList rows={5} />
      ) : ranking.isError ? (
        <ErrorState error={ranking.error} onRetry={ranking.refetch} />
      ) : (
        <>
          {podium.length > 0 ? (
            <Card className="overflow-hidden">
              <Podium rows={podium} />
            </Card>
          ) : (
            <Card>
              <EmptyState icon={Trophy} title="The race has not started" description="Verified reports, approved clean-ups, and event check-ins give barangays their eco score." />
            </Card>
          )}

          <Card title="All barangays" description="One point for each verified report, approved clean-up, and eco event check-in." bodyClassName="px-2 pb-2 sm:px-3 sm:pb-3">
            <ol className={clsx('divide-y divide-line', ranking.isPlaceholderData && 'opacity-60')}>
              {rows.map((row) => (
                <li key={row.barangay_id}>
                  <Link
                    to={`/app/barangays/${row.barangay_id}`}
                    className={clsx('flex items-center gap-3 rounded-xl px-2 py-3 transition-colors hover:bg-brand-50/60', (row.is_mine || row.represented) && 'bg-brand-50 ring-1 ring-brand-200 ring-inset')}
                  >
                    <span
                      className={clsx(
                        'tabular inline-flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                        row.score > 0 && row.rank <= 3 ? medalTone(row.rank) : 'bg-canvas text-muted',
                      )}
                    >
                      {row.rank}
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="flex items-center gap-1.5 truncate font-semibold text-ink">
                        {row.name}
                        {row.is_mine && <span className="text-xs font-medium text-brand-700">(your barangay)</span>}
                        {row.wins > 0 && (
                          <span className="palette-light inline-flex items-center gap-0.5 rounded-full bg-sun-100 px-1.5 text-[11px] font-bold text-sun-900" title={`${row.wins} challenge wins`}>
                            <Trophy aria-hidden="true" className="size-3" />
                            {row.wins}
                          </span>
                        )}
                      </span>
                      <ScoreParts row={row} className="mt-0.5" />
                    </span>
                    <span className="tabular shrink-0 text-right">
                      <span className="block font-display text-lg font-bold text-ink">{formatNumber(row.score)}</span>
                      <span className="block text-[11px] text-muted">{formatNumber(row.contributors)} people</span>
                    </span>
                    <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-faint" />
                  </Link>
                </li>
              ))}
            </ol>
            {!rows.length && <EmptyState icon={Landmark} title="No barangays yet" />}
          </Card>
        </>
      )}
    </div>
  )
}
