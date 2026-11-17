import { useQuery } from '@tanstack/react-query'
import { Flag } from 'lucide-react'
import { Link } from 'react-router'
import { StatusBadge } from '../../components/ui/Badge'
import { Card, CardLink } from '../../components/ui/Card'
import { EmptyState } from '../../components/ui/feedback'
import { PageHeader } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'
import { LeaderboardPanel } from '../gamification/LeaderboardPanel'
import { PointAdjustmentForm } from './PointAdjustmentForm'
import { PointRulesEditor } from './PointRulesEditor'

export function ParticipationPage() {
  useDocumentTitle('Participation & gamification')
  const { municipality } = useStaffMunicipality()

  const challenges = useQuery({
    queryKey: ['manage', 'challenges', { municipality_id: municipality?.id, status: 'active' }],
    queryFn: () => api.get('/manage/challenges', { status: 'active', per_page: 6 }).then((response) => response.data),
  })

  return (
    <div className="min-w-0 space-y-5">
      <PageHeader title="Participation & gamification" subtitle={`${municipality?.name ?? ''} · EcoPoints, rankings, and challenge activity`} />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <Card title="Community leaderboard" description="Only verified reports and completed challenges earn points.">
          <LeaderboardPanel municipalityId={municipality?.id} />
        </Card>

        <div className="min-w-0 space-y-5">
          <Card title="Active challenges" actions={<CardLink to="/menro/challenges">Manage challenges</CardLink>}>
            {challenges.data?.length ? (
              <ul className="divide-y divide-line">
                {challenges.data.map((challenge) => (
                  <li key={challenge.id} className="py-2.5">
                    <Link to={`/menro/challenges/${challenge.id}`} className="flex items-center justify-between gap-3 hover:text-brand-700">
                      <span className="min-w-0">
                        <span className="block truncate text-sm font-semibold">{challenge.title}</span>
                        <span className="block text-xs text-muted">
                          {formatNumber(challenge.participants_count)} participants · {formatNumber(challenge.completed_count)} completed · {formatNumber(challenge.rewarded_count)} rewarded
                        </span>
                      </span>
                      <StatusBadge status={challenge.status} />
                    </Link>
                  </li>
                ))}
              </ul>
            ) : (
              <EmptyState icon={Flag} title="No active challenges" description="Create a challenge to encourage verified reporting." className="py-6" />
            )}
          </Card>

          <Card title="EcoPoints rules" description="Applies to future events only; past entries never change.">
            <PointRulesEditor municipalityId={municipality?.id} />
          </Card>
        </div>
      </div>

      <Card title="Manual adjustment" description="For documented corrections or recognition. Every adjustment is audited.">
        <PointAdjustmentForm municipalityId={municipality?.id} />
      </Card>
    </div>
  )
}
