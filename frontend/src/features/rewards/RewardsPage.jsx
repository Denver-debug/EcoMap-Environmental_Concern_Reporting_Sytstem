import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { Award, Compass, Gift, Lock, QrCode, ShoppingBag, Sprout } from 'lucide-react'
import { useState } from 'react'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, Notice, SkeletonList } from '../../components/ui/feedback'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { PageHeader, Pagination } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { claimPayload, stockLabel } from '../../lib/rewards'
import { TicketQr } from '../events/TicketQr'
import { PointsPanel } from '../gamification/PointsPanel'

export const REWARD_ICONS = { eco_goods: ShoppingBag, plants: Sprout, certificate: Award, experience: Compass, other: Gift }

function RewardCard({ reward, onRedeem, unverified }) {
  const Icon = REWARD_ICONS[reward.kind.value] ?? Gift
  const stock = stockLabel(reward)

  return (
    <li className={clsx('flex flex-col rounded-[var(--radius-card)] border border-line bg-surface p-4 shadow-[var(--shadow-card)]', reward.locked && 'bg-canvas-raised')}>
      <div className="flex items-start gap-3">
        <span className={clsx('inline-flex size-11 shrink-0 items-center justify-center rounded-xl', reward.locked ? 'bg-canvas text-faint' : 'bg-sun-50 text-sun-700')}>
          {reward.locked ? <Lock aria-hidden="true" className="size-5" /> : <Icon aria-hidden="true" className="size-5" />}
        </span>
        <div className="min-w-0 flex-1">
          <h3 className="font-semibold break-words text-ink">{reward.title}</h3>
          <p className="text-xs text-muted">{reward.kind.label}</p>
        </div>
      </div>
      <p className="mt-3 flex-1 text-sm leading-6 break-words text-ink-soft">{reward.description}</p>
      <div className="mt-3 flex flex-wrap gap-1.5">
        <Badge tone="sun">{formatNumber(reward.cost)} EcoPoints</Badge>
        {reward.min_level > 1 && <Badge tone={reward.locked ? 'neutral' : 'brand'}>Level {reward.min_level} · {reward.min_level_name}</Badge>}
        {stock && <Badge tone={reward.remaining === 0 ? 'danger' : 'neutral'}>{stock}</Badge>}
      </div>
      {reward.refusal && <p className="mt-3 text-sm font-medium text-muted">{reward.refusal}</p>}
      <Button className="mt-3 w-full" icon={Gift} disabled={!reward.can_redeem || unverified} onClick={() => onRedeem(reward)}>
        Redeem
      </Button>
    </li>
  )
}

/** The claim code to show MENRO, with where and when to collect. */
function ClaimCodeModal({ redemption, timeZone, onClose, onCancel, cancelling }) {
  return (
    <Modal
      open={Boolean(redemption)}
      onClose={onClose}
      title={redemption?.reward?.title ?? 'Claim code'}
      description="Show this to MENRO staff when you collect your reward."
      footer={
        <>
          {redemption?.permissions?.can_cancel && (
            <Button variant="ghost" onClick={onCancel} loading={cancelling}>
              Cancel and refund
            </Button>
          )}
          <Button onClick={onClose}>Done</Button>
        </>
      }
    >
      {redemption && (
        <div className="space-y-4">
          <TicketQr code={redemption.claim_code} payload={claimPayload(redemption.claim_code)} label="Claim code" />
          <Notice tone="info" title="How to collect">
            {redemption.reward.claim_instructions}
          </Notice>
          <p className="text-xs text-muted">
            Redeemed {formatDateTime(redemption.redeemed_at, timeZone)} for {formatNumber(redemption.points)} EcoPoints. Cancel before you collect it to get the points back.
          </p>
        </div>
      )}
    </Modal>
  )
}

function RedemptionHistory({ timeZone, onShow }) {
  const [page, setPage] = useState(1)
  const redemptions = useQuery({
    queryKey: ['rewards', 'redemptions', page],
    queryFn: () => api.get('/reward-redemptions', { page, per_page: 10 }),
    placeholderData: keepPreviousData,
  })

  if (redemptions.isLoading) return <SkeletonList rows={2} />
  if (redemptions.isError) return <ErrorState error={redemptions.error} onRetry={redemptions.refetch} />
  if (!redemptions.data?.data?.length) {
    return <EmptyState icon={Gift} title="Nothing redeemed yet" description="Rewards you redeem appear here with their claim codes." className="py-6" />
  }

  return (
    <>
      <ul className="divide-y divide-line">
        {redemptions.data.data.map((redemption) => {
          const pending = redemption.status.value === 'pending'
          return (
            <li key={redemption.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0">
                <p className="text-sm font-semibold break-words text-ink">{redemption.reward.title}</p>
                <p className="text-xs text-muted">
                  {formatNumber(redemption.points)} EcoPoints · {formatDateTime(redemption.redeemed_at, timeZone, { withYear: true })}
                  {redemption.claimed_at && ` · collected ${formatDateTime(redemption.claimed_at, timeZone)}`}
                </p>
                {redemption.cancellation_reason && <p className="mt-0.5 text-xs text-danger-700">MENRO cancelled it: {redemption.cancellation_reason}. Points refunded.</p>}
              </div>
              <div className="flex shrink-0 items-center gap-2">
                <StatusBadge status={redemption.status} />
                {pending && (
                  <Button size="sm" variant="secondary" icon={QrCode} onClick={() => onShow(redemption)}>
                    Claim code
                  </Button>
                )}
              </div>
            </li>
          )
        })}
      </ul>
      <Pagination meta={redemptions.data.meta} onPageChange={setPage} />
    </>
  )
}

export function RewardsPage() {
  useDocumentTitle('Rewards')
  const { user } = useAuth()
  const { features } = useSettings()
  const toast = useToast()
  const { celebrate } = useCelebration()
  const queryClient = useQueryClient()
  const [confirming, setConfirming] = useState(null)
  const [showing, setShowing] = useState(null)
  const timeZone = user?.municipality?.timezone
  const unverified = user?.email_verified === false

  const catalog = useQuery({
    queryKey: ['rewards', 'catalog'],
    queryFn: () => api.get('/rewards'),
    enabled: features.gamification,
  })

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['rewards'] })
    queryClient.invalidateQueries({ queryKey: ['gamification'] })
  }

  const redeem = useMutation({
    mutationFn: (reward) => api.post(`/rewards/${reward.id}/redemptions`).then((response) => response.data),
    onSuccess: (redemption) => {
      setConfirming(null)
      refresh()
      celebrate({
        tone: 'success',
        icon: Gift,
        eyebrow: 'Reward redeemed',
        title: redemption.reward.title,
        message: 'Your claim code is ready. Show it to MENRO staff when you collect your reward.',
        points: 0,
        actions: [{ label: 'Show claim code', onClick: () => setShowing(redemption) }],
      })
    },
    onError: (error) => {
      setConfirming(null)
      toast.error(error.field?.('reward') ?? error.message)
      refresh()
    },
  })

  const cancel = useMutation({
    mutationFn: (redemption) => api.post(`/reward-redemptions/${redemption.id}/cancellation`),
    onSuccess: () => {
      toast.info('Redemption cancelled. Your EcoPoints were refunded.')
      setShowing(null)
      refresh()
    },
    onError: (error) => toast.error(error.field?.('redemption') ?? error.message),
  })

  if (!features.gamification) {
    return <EmptyState icon={Gift} title="Rewards are turned off" description="Your municipality is not offering EcoPoints rewards right now." />
  }

  const rewards = catalog.data?.data ?? []
  const meta = catalog.data?.meta

  return (
    <div className="space-y-5">
      <PageHeader
        title="Rewards"
        subtitle={`Trade your EcoPoints for rewards from MENRO${user?.municipality ? ` ${user.municipality.name}` : ''}. Redeeming never lowers your level or rank.`}
      />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <div className="space-y-5">
          <PointsPanel balance={meta?.balance} level={meta?.level} loading={catalog.isLoading} linkTo="/app/profile">
            Higher levels unlock more rewards. Keep reporting, joining events, and cleaning up.
          </PointsPanel>
          <Card title="My rewards">
            <RedemptionHistory timeZone={timeZone} onShow={setShowing} />
          </Card>
        </div>

        <Card title="Available rewards" description="Collected in person: MENRO scans your claim code when they hand the reward over.">
          {unverified && (
            <Notice tone="attention" className="mb-4">
              Verify your email address to redeem rewards.
            </Notice>
          )}
          {catalog.isLoading ? (
            <SkeletonList rows={3} />
          ) : catalog.isError ? (
            <ErrorState error={catalog.error} onRetry={catalog.refetch} />
          ) : rewards.length ? (
            <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              {rewards.map((reward) => (
                <RewardCard key={reward.id} reward={reward} onRedeem={setConfirming} unverified={unverified} />
              ))}
            </ul>
          ) : (
            <EmptyState icon={Gift} title="No rewards yet" description="MENRO has not added rewards for your municipality. Your EcoPoints keep counting in the meantime." />
          )}
        </Card>
      </div>

      <ConfirmDialog
        open={Boolean(confirming)}
        onClose={() => setConfirming(null)}
        title={`Redeem ${confirming?.title ?? 'this reward'}?`}
        message={
          confirming &&
          `${formatNumber(confirming.cost)} EcoPoints are taken from your balance now (${formatNumber(meta?.balance ?? 0)} → ${formatNumber((meta?.balance ?? 0) - confirming.cost)}). You can cancel for a full refund until you collect it.`
        }
        confirmLabel="Redeem"
        loading={redeem.isPending}
        onConfirm={() => redeem.mutate(confirming)}
      >
        {confirming && <p className="mt-3 text-sm text-muted">{confirming.claim_instructions}</p>}
      </ConfirmDialog>

      <ClaimCodeModal redemption={showing} timeZone={timeZone} onClose={() => setShowing(null)} onCancel={() => cancel.mutate(showing)} cancelling={cancel.isPending} />
    </div>
  )
}
