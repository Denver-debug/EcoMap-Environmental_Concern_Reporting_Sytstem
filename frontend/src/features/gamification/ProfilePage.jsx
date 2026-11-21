import { keepPreviousData, useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { Award, BadgeCheck, Coins, Gift, Sparkles, Trophy } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { Card, StatCard } from '../../components/ui/Card'
import { EmptyState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { gamificationSummaryQuery } from '../../lib/queries'
import { AppearanceOptions } from '../../components/layout/AppearanceMenu'
import { PasswordForm, ProfileForm } from '../auth/AccountForms'
import { EmailChangeForm, LinkedAccounts, SignedInDevices, TwoFactorSettings } from '../auth/SecuritySettings'
import { PushSettings } from '../notifications/PushSettings'
import { BadgeGrid } from './BadgeGrid'
import { LevelMeter } from './PointsPanel'
import { useRewardMoments } from './useRewardMoments'

export function PointsHistory({ timeZone }) {
  const [page, setPage] = useState(1)
  const history = useQuery({
    queryKey: ['gamification', 'transactions', page],
    queryFn: () => api.get('/gamification/transactions', { page, per_page: 10 }),
    placeholderData: keepPreviousData,
  })

  if (history.isLoading) return <SkeletonList rows={3} />
  if (!history.data?.data?.length) {
    return <EmptyState icon={Coins} title="No EcoPoints yet" description="Points are credited when MENRO verifies your reports and when you complete challenges. Spend them on rewards." />
  }

  return (
    <>
      <ul className="divide-y divide-line">
        {history.data.data.map((entry) => (
          <li key={entry.id} className="flex items-start justify-between gap-3 py-3">
            <div className="min-w-0">
              <p className="text-sm font-semibold break-words text-ink">{entry.reason}</p>
              <p className="text-xs text-muted">
                {entry.type_label} · {formatDateTime(entry.created_at, timeZone, { withYear: true })}
                {entry.concern && (
                  <>
                    {' · '}
                    <Link to={`/app/reports/${entry.concern.id}`} className="font-mono text-brand-700 hover:underline">
                      {entry.concern.reference}
                    </Link>
                  </>
                )}
                {entry.gallery_post && (
                  <>
                    {' · '}
                    <Link to={`/app/gallery/${entry.gallery_post.id}`} className="text-brand-700 hover:underline">
                      View post
                    </Link>
                  </>
                )}
              </p>
            </div>
            <span className={clsx('tabular shrink-0 text-sm font-bold', entry.points >= 0 ? 'text-brand-700' : 'text-danger-700')}>
              {entry.points >= 0 ? '+' : ''}
              {formatNumber(entry.points)}
            </span>
          </li>
        ))}
      </ul>
      <Pagination meta={history.data.meta} onPageChange={setPage} />
    </>
  )
}

export function ProfilePage() {
  useDocumentTitle('Profile')
  const { user } = useAuth()
  const { features } = useSettings()
  const summary = useQuery({ ...gamificationSummaryQuery(), enabled: features.gamification })
  const timeZone = user?.municipality?.timezone
  const earned = (summary.data?.badges ?? []).filter((badge) => badge.earned_at).length
  useRewardMoments(summary.data)

  return (
    <div className="space-y-5">
      <PageHeader title="Profile" subtitle={user?.municipality ? `${user.municipality.name}${user.barangay ? ` · Brgy. ${user.barangay.name}` : ''}` : 'Community member'} />

      {features.gamification && (
        <>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            <StatCard label="EcoPoints" value={formatNumber(summary.data?.balance ?? 0)} tone="points" icon={Coins} />
            <StatCard label="Verified reports" value={formatNumber(summary.data?.verified_reports ?? 0)} icon={BadgeCheck} />
            <StatCard label="Challenges completed" value={formatNumber(summary.data?.challenges_completed ?? 0)} icon={Trophy} accent="coral" />
            <StatCard label="Badges" value={formatNumber(earned)} icon={Award} accent="sun" />
            <StatCard label="Clean-ups approved" value={formatNumber(summary.data?.clean_ups ?? 0)} icon={Sparkles} accent="lagoon" />
            <StatCard label="Contest wins" value={formatNumber(summary.data?.contest_wins ?? 0)} icon={Trophy} accent="sun" />
            <section className="surface-sun col-span-2 rounded-[var(--radius-card)] p-4 shadow-[var(--shadow-card)] sm:p-5">
              <div className="flex items-center justify-between gap-2">
                <p className="text-sm font-semibold text-sun-900">Eco level</p>
                <Link to="/app/rewards" className="inline-flex items-center gap-1 rounded-full bg-surface/70 px-3 py-1 text-sm font-semibold text-sun-900 shadow-sm hover:bg-surface">
                  <Gift aria-hidden="true" className="size-4" />
                  Rewards
                </Link>
              </div>
              <LevelMeter level={summary.data?.level} />
            </section>
          </div>

          <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <Card title="EcoPoints history" description="An auditable record: each verified report is credited once.">
              <PointsHistory timeZone={timeZone} />
            </Card>
            <Card title="Badges">
              {summary.isLoading ? <SkeletonList rows={2} /> : <BadgeGrid badges={summary.data?.badges} timeZone={timeZone} />}
            </Card>
          </div>
        </>
      )}

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <Card title="Profile" description="How MENRO personnel see you. Public leaderboards show only your first name and last initial.">
          <ProfileForm />
        </Card>
        <Card title="Password">
          <PasswordForm />
        </Card>
        <Card title="Email address" description="A new address confirms through a link before it is used.">
          <EmailChangeForm />
        </Card>
        <Card title="Two-factor authentication" description="A code from your phone at every sign-in, so a stolen password alone cannot open your account.">
          <TwoFactorSettings />
        </Card>
        <Card title="Linked accounts" description="Other ways to sign in to this account.">
          <LinkedAccounts />
        </Card>
        <Card title="Signed-in devices" description="Sign out a device you no longer use or do not recognize.">
          <SignedInDevices />
        </Card>
        <Card title="Push notifications" description="Report updates, badges, and events on this phone or computer, even when EcoMap is closed.">
          <PushSettings />
        </Card>
      </div>

      <Card title="Appearance" description="Light, dark, or matching your device. Saved to your account.">
        <AppearanceOptions />
      </Card>
    </div>
  )
}
