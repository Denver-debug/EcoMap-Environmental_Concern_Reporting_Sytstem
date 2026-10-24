import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { Trophy } from 'lucide-react'
import { useState } from 'react'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'

const PERIODS = [
  { value: 'week', label: 'This week' },
  { value: 'month', label: 'This month' },
  { value: 'year', label: 'This year' },
  { value: 'all', label: 'All time' },
]

/**
 * Individual (public display names only) and barangay leaderboards for one
 * municipality.
 */
export function LeaderboardPanel({ municipalityId }) {
  const [type, setType] = useState('individual')
  const [period, setPeriod] = useState('month')

  const leaderboard = useQuery({
    queryKey: ['leaderboard', municipalityId ?? 'mine', type, period],
    queryFn: () => api.get('/leaderboard', { type, period, municipality_id: municipalityId }).then((response) => response.data),
  })

  const entries = leaderboard.data?.entries ?? []

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 sm:max-w-md">
        <FilterSelect
          label="Leaderboard"
          value={type}
          onChange={(event) => setType(event.target.value)}
          options={[
            { value: 'individual', label: 'Residents' },
            { value: 'barangay', label: 'Barangays' },
          ]}
        />
        <FilterSelect label="Period" value={period} onChange={(event) => setPeriod(event.target.value)} options={PERIODS} />
      </div>

      {leaderboard.isLoading ? (
        <SkeletonList rows={5} />
      ) : leaderboard.isError ? (
        <ErrorState error={leaderboard.error} onRetry={leaderboard.refetch} />
      ) : entries.length === 0 ? (
        <EmptyState icon={Trophy} title="No rankings yet" description="Rankings appear once reports are verified in this period." />
      ) : (
        <ol className="divide-y divide-line">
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
                  {entry.name}
                  {entry.is_me && <span className="ml-1.5 text-xs font-medium text-brand-700">(you)</span>}
                </span>
                {type === 'barangay' && <span className="block text-xs text-muted">{formatNumber(entry.contributors)} contributors</span>}
              </span>
              <span className="tabular shrink-0 text-sm font-semibold text-ink">
                {type === 'barangay' ? `${formatNumber(entry.verified_reports)} verified` : `${formatNumber(entry.points)} pts`}
              </span>
            </li>
          ))}
        </ol>
      )}

      {type === 'individual' && leaderboard.data?.me?.rank && leaderboard.data.me.rank > entries.length && (
        <p className="text-sm text-muted">
          Your rank: <span className="font-semibold text-ink">#{leaderboard.data.me.rank}</span> with {formatNumber(leaderboard.data.me.points)} points.
        </p>
      )}
    </div>
  )
}
