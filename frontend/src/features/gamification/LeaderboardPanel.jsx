import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { Trophy } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { Pagination } from '../../components/ui/navigation'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'

const PER_PAGE = 10

const PERIODS = [
  { value: 'week', label: 'This week' },
  { value: 'month', label: 'This month' },
  { value: 'year', label: 'This year' },
  { value: 'all', label: 'All time' },
]

/**
 * Individual (public display names only) and barangay leaderboards for one
 * municipality, ten ranks per page.
 */
export function LeaderboardPanel({ municipalityId }) {
  const [type, setType] = useState('individual')
  const [period, setPeriod] = useState('month')
  const [page, setPage] = useState(1)

  const leaderboard = useQuery({
    queryKey: ['leaderboard', municipalityId ?? 'mine', type, period, page],
    queryFn: () => api.get('/leaderboard', { type, period, municipality_id: municipalityId, page, per_page: PER_PAGE }),
    // Keep the current page on screen while the next one loads, but never show another board's rows.
    placeholderData: (previous) => (previous?.data.type === type && previous?.data.period === period ? previous : undefined),
  })

  const entries = leaderboard.data?.data.entries ?? []
  const me = type === 'individual' ? leaderboard.data?.data.me : null
  const myPage = me?.rank ? Math.ceil(me.rank / PER_PAGE) : null

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 sm:max-w-md">
        <FilterSelect
          label="Leaderboard"
          value={type}
          onChange={(event) => {
            setType(event.target.value)
            setPage(1)
          }}
          options={[
            { value: 'individual', label: 'Residents' },
            { value: 'barangay', label: 'Barangays' },
          ]}
        />
        <FilterSelect
          label="Period"
          value={period}
          onChange={(event) => {
            setPeriod(event.target.value)
            setPage(1)
          }}
          options={PERIODS}
        />
      </div>

      {leaderboard.isLoading ? (
        <SkeletonList rows={5} />
      ) : leaderboard.isError ? (
        <ErrorState error={leaderboard.error} onRetry={leaderboard.refetch} />
      ) : entries.length === 0 ? (
        <EmptyState icon={Trophy} title="No rankings yet" description="Rankings appear once there is verified activity in this period." />
      ) : (
        <div>
          <ol className={clsx('divide-y divide-line transition-opacity', leaderboard.isPlaceholderData && 'opacity-60')}>
            {entries.map((entry) => (
              <li key={entry.user_id ?? entry.barangay_id} className={clsx('flex items-center gap-3 py-2.5', entry.is_me && 'rounded-lg bg-brand-50 px-2')}>
                <span
                  className={clsx(
                    'tabular inline-flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                    entry.rank === 1 ? 'bg-attention-100 text-attention-700' : entry.rank <= 3 ? 'bg-brand-100 text-brand-800' : 'bg-canvas text-muted',
                  )}
                >
                  {entry.rank}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold text-ink">
                    {type === 'barangay' ? (
                      <Link to={`/app/barangays/${entry.barangay_id}`} className="hover:text-brand-700 hover:underline">
                        {entry.name}
                      </Link>
                    ) : (
                      entry.name
                    )}
                    {entry.is_me && <span className="ml-1.5 text-xs font-medium text-brand-700">(you)</span>}
                  </span>
                  {type === 'barangay' && (
                    <span className="block text-xs text-muted">
                      {formatNumber(entry.contributors)} {entry.contributors === 1 ? 'contributor' : 'contributors'} · {formatNumber(entry.verified_reports)} reports, {formatNumber(entry.clean_ups ?? 0)} clean-ups,{' '}
                      {formatNumber(entry.event_check_ins ?? 0)} check-ins
                    </span>
                  )}
                </span>
                <span className="tabular shrink-0 text-sm font-semibold text-ink">
                  {type === 'barangay' ? `${formatNumber(entry.score ?? entry.verified_reports)} eco score` : `${formatNumber(entry.points)} pts`}
                </span>
              </li>
            ))}
          </ol>
          <Pagination meta={leaderboard.data.meta} onPageChange={setPage} />
        </div>
      )}

      {myPage && myPage !== leaderboard.data?.meta.current_page && (
        <p className="text-sm text-muted">
          Your rank: <span className="font-semibold text-ink">#{me.rank}</span> with {formatNumber(me.points)} points.{' '}
          <button type="button" onClick={() => setPage(myPage)} className="font-semibold text-brand-700 hover:underline">
            Show my position
          </button>
        </p>
      )}
    </div>
  )
}
