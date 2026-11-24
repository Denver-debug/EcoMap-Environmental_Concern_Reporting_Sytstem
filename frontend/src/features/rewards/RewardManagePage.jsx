import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { CircleCheck, CircleX, Gift, HandHeart, Pencil, Plus, TriangleAlert } from 'lucide-react'
import { useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, FormError, SkeletonList } from '../../components/ui/feedback'
import { Checkbox, SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { Modal } from '../../components/ui/Modal'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useAuth } from '../../hooks/useAuth'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber, fromLocalInput, toLocalInput } from '../../lib/format'
import { municipalitiesQuery } from '../../lib/queries'
import { ECO_LEVELS, parseClaimCode, REWARD_KINDS, stockLabel } from '../../lib/rewards'
import { QrScanner } from '../events/QrScanner'

const SECTIONS = [
  { value: 'hand-over', label: 'Hand-over' },
  { value: 'redemptions', label: 'Redemptions' },
  { value: 'catalog', label: 'Catalog' },
]

const RESULT_STYLES = {
  success: { icon: CircleCheck, className: 'bg-success-100 text-success-800 ring-success-200' },
  repeat: { icon: TriangleAlert, className: 'bg-attention-50 text-attention-700 ring-attention-100' },
  error: { icon: CircleX, className: 'bg-danger-50 text-danger-700 ring-danger-100' },
}

function ClaimResult({ result }) {
  const style = RESULT_STYLES[result.kind]

  return (
    <div className={clsx('flex items-start gap-3 rounded-xl p-4 ring-1 ring-inset', style.className)}>
      <style.icon aria-hidden="true" className="mt-0.5 size-6 shrink-0" />
      <div className="min-w-0">
        <p className="font-semibold break-words">{result.title}</p>
        {result.detail && <p className="text-sm break-words opacity-90">{result.detail}</p>}
      </div>
    </div>
  )
}

/** Scan or type a claim code; the latest result is announced to screen readers. */
function HandOverPanel() {
  const queryClient = useQueryClient()
  const [code, setCode] = useState('')
  const [result, setResult] = useState(null)
  // The camera keeps seeing a code while the resident holds it up.
  const handledRef = useRef(new Set())

  const claim = useMutation({
    mutationFn: (claimCode) => api.post('/manage/reward-redemptions/claims', { code: claimCode }),
    onSuccess: (response, claimCode) => {
      handledRef.current.add(claimCode)
      const { redemption, already_claimed: repeat } = response.data
      setResult(
        repeat
          ? { kind: 'repeat', title: `Already handed over · ${redemption.user.name}`, detail: `${redemption.reward.title}, collected ${formatDateTime(redemption.claimed_at)}.` }
          : { kind: 'success', title: `Hand over: ${redemption.reward.title}`, detail: `To ${redemption.user.name}. Recorded as collected.` },
      )
      setCode('')
      queryClient.invalidateQueries({ queryKey: ['manage', 'rewards'] })
    },
    onError: (error) => setResult({ kind: 'error', title: error.field?.('code') ?? error.message }),
  })

  const submit = (text, { scanned = false } = {}) => {
    if (claim.isPending) return
    const parsed = parseClaimCode(text)
    if (!parsed) {
      setResult({ kind: 'error', title: 'That is not an EcoMap claim code.', detail: 'Ask the resident to open Rewards in EcoMap and tap Claim code.' })
      return
    }
    if (scanned && handledRef.current.has(parsed)) return
    claim.mutate(parsed)
  }

  return (
    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <div className="space-y-4">
        <QrScanner onScan={(text) => submit(text, { scanned: true })} busy={claim.isPending} noun="claim code" />
        <form
          className="flex items-end gap-2"
          onSubmit={(form) => {
            form.preventDefault()
            submit(code)
          }}
        >
          <TextField
            label="Or type the claim code"
            value={code}
            onChange={(change) => setCode(change.target.value)}
            placeholder="K7QM-4D2P"
            autoComplete="off"
            autoCapitalize="characters"
            spellCheck={false}
            className="min-w-0 flex-1"
            inputClassName="font-mono uppercase tracking-widest"
          />
          <Button type="submit" variant="secondary" loading={claim.isPending} disabled={!code.trim()}>
            Hand over
          </Button>
        </form>
        <p className="text-xs text-muted">Confirm the name shown matches the person collecting before you hand the reward over.</p>
      </div>
      <div aria-live="polite">
        {result ? (
          <ClaimResult result={result} />
        ) : (
          <EmptyState icon={HandHeart} title="Ready to hand rewards over" description="Scan the resident's claim code or type it. Each redemption is handed over once." className="py-6" />
        )}
      </div>
    </div>
  )
}

const REDEMPTION_FILTERS = [
  { value: 'pending', label: 'Ready to claim' },
  { value: 'claimed', label: 'Claimed' },
  { value: 'cancelled', label: 'Cancelled' },
  { value: '', label: 'All' },
]

function RedemptionsPanel({ canManage }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [status, setStatus] = useState('pending')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [cancelling, setCancelling] = useState(null)
  const [reason, setReason] = useState('')
  const term = useDebouncedValue(search)

  const query = { status: status || undefined, search: term || undefined, page }
  const redemptions = useQuery({
    queryKey: ['manage', 'rewards', 'redemptions', query],
    queryFn: () => api.get('/manage/reward-redemptions', query),
    placeholderData: keepPreviousData,
  })

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['manage', 'rewards'] })
  const handOver = useMutation({
    mutationFn: (redemption) => api.post('/manage/reward-redemptions/claims', { redemption_id: redemption.id }),
    onSuccess: (response) => {
      toast.success(`${response.data.redemption.reward.title} handed over to ${response.data.redemption.user.name}.`)
      refresh()
    },
    onError: (error) => toast.error(error.field?.('code') ?? error.message),
  })
  const cancel = useMutation({
    mutationFn: () => api.post(`/manage/reward-redemptions/${cancelling.id}/cancellation`, { reason }),
    onSuccess: () => {
      toast.info('Redemption cancelled. The resident was refunded and told why.')
      setCancelling(null)
      setReason('')
      refresh()
    },
  })

  return (
    <div className="space-y-3">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <Tabs
          tabs={REDEMPTION_FILTERS}
          value={status}
          onChange={(value) => {
            setStatus(value)
            setPage(1)
          }}
          label="Redemption status"
        />
        <SearchInput
          label="Search residents"
          value={search}
          onChange={(value) => {
            setSearch(value)
            setPage(1)
          }}
          placeholder="Name"
          className="sm:max-w-xs"
        />
      </div>
      {redemptions.isLoading ? (
        <SkeletonList rows={3} />
      ) : redemptions.isError ? (
        <ErrorState error={redemptions.error} onRetry={redemptions.refetch} />
      ) : redemptions.data?.data?.length ? (
        <div className={redemptions.isFetching ? 'opacity-70' : undefined}>
          <ResponsiveTable
            caption="Reward redemptions"
            rows={redemptions.data.data}
            columns={[
              {
                key: 'resident',
                header: 'Resident',
                primary: true,
                render: (row) => (
                  <span className="block min-w-0">
                    <span className="block break-words">{row.user?.name}</span>
                    <span className="block text-xs font-normal text-muted">{row.reward.title}</span>
                  </span>
                ),
              },
              { key: 'status', header: 'Status', render: (row) => <StatusBadge status={row.status} /> },
              { key: 'points', header: 'Points', render: (row) => formatNumber(row.points) },
              { key: 'redeemed', header: 'Redeemed', hideOnMobile: true, render: (row) => formatDateTime(row.redeemed_at) },
              {
                key: 'outcome',
                header: 'Outcome',
                render: (row) =>
                  row.claimed_at
                    ? `Collected ${formatDateTime(row.claimed_at)}${row.claimed_by ? ` · ${row.claimed_by}` : ''}`
                    : row.cancelled_at
                      ? row.cancelled_by_resident
                        ? 'Cancelled by the resident'
                        : `Cancelled: ${row.cancellation_reason}`
                      : '—',
              },
              {
                key: 'actions',
                header: <span className="sr-only">Actions</span>,
                render: (row) =>
                  row.status.value === 'pending' && (
                    <span className="flex flex-wrap gap-2">
                      <Button size="sm" variant="secondary" onClick={() => handOver.mutate(row)} loading={handOver.isPending && handOver.variables?.id === row.id}>
                        Hand over
                      </Button>
                      {canManage && row.permissions.can_cancel && (
                        <Button size="sm" variant="ghost" onClick={() => setCancelling(row)}>
                          Cancel
                        </Button>
                      )}
                    </span>
                  ),
              },
            ]}
          />
          <Pagination meta={redemptions.data.meta} onPageChange={setPage} />
        </div>
      ) : (
        <EmptyState icon={Gift} title="No redemptions here" description="Redemptions appear here as soon as residents redeem a reward." className="py-6" />
      )}

      <Modal
        open={Boolean(cancelling)}
        onClose={() => setCancelling(null)}
        title="Cancel this redemption?"
        description={cancelling && `${cancelling.user?.name} gets their ${formatNumber(cancelling.points)} EcoPoints back and is told your reason.`}
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setCancelling(null)} disabled={cancel.isPending}>
              Keep it
            </Button>
            <Button variant="danger" onClick={() => cancel.mutate()} loading={cancel.isPending} disabled={!reason.trim()}>
              Cancel and refund
            </Button>
          </>
        }
      >
        <TextareaField label="Reason" required rows={3} maxLength={500} value={reason} onChange={(change) => setReason(change.target.value)} error={cancel.error?.field?.('reason') ?? cancel.error?.message} hint="For example: the seedlings ran out. The resident sees this." />
      </Modal>
    </div>
  )
}

function initialValues(reward, municipality) {
  const timeZone = reward?.municipality?.timezone ?? municipality?.timezone
  return {
    title: reward?.title ?? '',
    kind: reward?.kind.value ?? 'eco_goods',
    description: reward?.description ?? '',
    municipality_id: reward?.municipality_id ?? municipality?.id ?? '',
    cost: reward?.cost ?? 200,
    min_level: reward?.min_level ?? 2,
    stock: reward?.stock ?? '',
    per_user_limit: reward ? (reward.per_user_limit ?? '') : 1,
    claim_instructions: reward?.claim_instructions ?? '',
    is_active: reward?.is_active ?? true,
    available_until_local: reward?.available_until ? toLocalInput(reward.available_until, timeZone) : '',
  }
}

function RewardFormModal({ open, reward, onClose, isSystemAdmin }) {
  const { municipality } = useStaffMunicipality()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState(() => initialValues(reward, municipality))
  const municipalities = useQuery({ ...municipalitiesQuery(), enabled: isSystemAdmin })
  const selected = (municipalities.data ?? []).find((item) => item.id === Number(values.municipality_id)) ?? municipality
  const timeZone = selected?.timezone ?? 'Asia/Manila'

  const save = useMutation({
    mutationFn: () => {
      const body = {
        title: values.title,
        kind: values.kind,
        description: values.description,
        municipality_id: Number(values.municipality_id) || null,
        cost: Number(values.cost),
        min_level: Number(values.min_level),
        stock: values.stock === '' ? null : Number(values.stock),
        per_user_limit: values.per_user_limit === '' ? null : Number(values.per_user_limit),
        claim_instructions: values.claim_instructions,
        is_active: values.is_active,
        available_until: values.available_until_local ? fromLocalInput(values.available_until_local, timeZone) : null,
      }
      return reward ? api.put(`/manage/rewards/${reward.id}`, body) : api.post('/manage/rewards', body)
    },
    onSuccess: () => {
      toast.success(reward ? 'Reward updated.' : 'Reward added. Residents can redeem it now.')
      queryClient.invalidateQueries({ queryKey: ['manage', 'rewards'] })
      onClose()
    },
  })

  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (input) => setValues((current) => ({ ...current, [field]: input.target.value }))

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={reward ? `Edit · ${reward.title}` : 'New reward'}
      description="Rewards are non-monetary: goods, seedlings, certificates, or experiences MENRO hands over in person."
      size="lg"
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
            Cancel
          </Button>
          <Button onClick={() => save.mutate()} loading={save.isPending}>
            {reward ? 'Save changes' : 'Add reward'}
          </Button>
        </>
      }
    >
      <form
        noValidate
        className="space-y-4"
        onSubmit={(submit) => {
          submit.preventDefault()
          save.mutate()
        }}
      >
        <FormError error={save.error} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <TextField label="Title" required maxLength={120} value={values.title} onChange={set('title')} error={fieldError('title')} placeholder="Reusable eco-bag" className="sm:col-span-2" />
          <SelectField label="Kind" required value={values.kind} onChange={set('kind')} options={REWARD_KINDS} error={fieldError('kind')} />
          {isSystemAdmin ? (
            <SelectField
              label="Municipality"
              required
              disabled={Boolean(reward)}
              placeholder="Select municipality"
              value={values.municipality_id}
              onChange={set('municipality_id')}
              options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
              error={fieldError('municipality_id')}
            />
          ) : (
            <p className="self-end pb-2 text-sm text-muted">Municipality: {selected?.name}</p>
          )}
          <TextareaField label="Description" required rows={3} maxLength={2000} value={values.description} onChange={set('description')} error={fieldError('description')} className="sm:col-span-2" />
          <TextField label="Cost in EcoPoints" type="number" min={1} required value={values.cost} onChange={set('cost')} error={fieldError('cost')} hint="Spent when the resident redeems. Changes apply to new redemptions only." />
          <SelectField
            label="Minimum eco level"
            required
            value={values.min_level}
            onChange={set('min_level')}
            options={ECO_LEVELS.map((level) => ({ value: level.level, label: `Level ${level.level} · ${level.name} (${formatNumber(level.min)}+ earned)` }))}
            error={fieldError('min_level')}
            hint="Levels come from points earned over time, so spending never locks a resident out."
          />
          <TextField label="Stock" type="number" min={0} value={values.stock} onChange={set('stock')} error={fieldError('stock')} hint="Units available in total. Leave empty for no limit." />
          <TextField label="Per resident" type="number" min={1} value={values.per_user_limit} onChange={set('per_user_limit')} error={fieldError('per_user_limit')} hint="How many times one resident may redeem it. Empty for no limit." />
          <TextareaField
            label="How to collect"
            required
            rows={2}
            maxLength={1000}
            value={values.claim_instructions}
            onChange={set('claim_instructions')}
            error={fieldError('claim_instructions')}
            hint="Where and when, shown with the claim code."
            placeholder="MENRO office, Municipal Hall, Monday to Friday, 8 AM to 5 PM."
            className="sm:col-span-2"
          />
          <TextField label="Available until" type="datetime-local" value={values.available_until_local} onChange={set('available_until_local')} error={fieldError('available_until')} hint={`Optional, in ${timeZone}.`} />
          <Checkbox
            label="Residents can redeem it"
            description="Turn off to hide it from the catalog. Waiting redemptions can still be handed over."
            checked={values.is_active}
            onChange={(change) => setValues((current) => ({ ...current, is_active: change.target.checked }))}
            className="self-end"
          />
        </div>
      </form>
    </Modal>
  )
}

function CatalogPanel({ canManage, isSystemAdmin }) {
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState(null)
  const rewards = useQuery({
    queryKey: ['manage', 'rewards', 'catalog', page],
    queryFn: () => api.get('/manage/rewards', { page }),
    placeholderData: keepPreviousData,
  })

  return (
    <div className="space-y-3">
      {canManage && (
        <div className="flex justify-end">
          <Button icon={Plus} onClick={() => setEditing({})}>
            New reward
          </Button>
        </div>
      )}
      {rewards.isLoading ? (
        <SkeletonList rows={3} />
      ) : rewards.isError ? (
        <ErrorState error={rewards.error} onRetry={rewards.refetch} />
      ) : rewards.data?.data?.length ? (
        <>
          <ResponsiveTable
            caption="Rewards catalog"
            rows={rewards.data.data}
            columns={[
              {
                key: 'title',
                header: 'Reward',
                primary: true,
                render: (row) => (
                  <span className="block min-w-0">
                    <span className="block break-words">{row.title}</span>
                    <span className="mt-0.5 flex flex-wrap gap-1.5 text-xs font-normal text-muted">
                      {row.kind.label}
                      {isSystemAdmin && row.municipality ? ` · ${row.municipality.name}` : ''}
                      {!row.is_available && <Badge>{row.is_active ? 'Ended' : 'Hidden'}</Badge>}
                    </span>
                  </span>
                ),
              },
              { key: 'cost', header: 'Cost', render: (row) => `${formatNumber(row.cost)} pts` },
              { key: 'level', header: 'Level', render: (row) => `${row.min_level} · ${row.min_level_name}` },
              { key: 'stock', header: 'Stock', render: (row) => stockLabel(row) ?? 'No limit' },
              { key: 'redeemed', header: 'Redeemed', render: (row) => `${formatNumber(row.pending_count ?? 0)} waiting · ${formatNumber(row.claimed_count ?? 0)} claimed` },
              {
                key: 'actions',
                header: <span className="sr-only">Actions</span>,
                render: (row) =>
                  row.permissions.can_manage && (
                    <Button size="sm" variant="ghost" icon={Pencil} onClick={() => setEditing(row)}>
                      Edit
                    </Button>
                  ),
              },
            ]}
          />
          <Pagination meta={rewards.data.meta} onPageChange={setPage} />
        </>
      ) : (
        <EmptyState
          icon={Gift}
          title="No rewards yet"
          description="Offer seedlings, eco-bags, or certificates so residents with many EcoPoints have something to work toward."
          action={canManage && <Button onClick={() => setEditing({})}>New reward</Button>}
        />
      )}
      {editing && <RewardFormModal open reward={editing.id ? editing : null} onClose={() => setEditing(null)} isSystemAdmin={isSystemAdmin} />}
    </div>
  )
}

export function RewardManagePage() {
  useDocumentTitle('Rewards')
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const section = SECTIONS.find((item) => item.value === params.get('tab'))?.value ?? 'hand-over'
  const canManage = Boolean(user?.abilities?.manage_office)
  const isSystemAdmin = Boolean(user?.abilities?.manage_platform)

  return (
    <div className="space-y-5">
      <PageHeader title="Rewards" subtitle="Residents spend EcoPoints on rewards from your catalog and collect them in person with a claim code." />
      <Tabs tabs={SECTIONS} value={section} onChange={(value) => setParams(value === 'hand-over' ? {} : { tab: value }, { replace: true })} label="Reward sections" />
      <Card bodyClassName="p-3 sm:p-4">
        {section === 'hand-over' && <HandOverPanel />}
        {section === 'redemptions' && <RedemptionsPanel canManage={canManage} />}
        {section === 'catalog' && <CatalogPanel canManage={canManage} isSystemAdmin={isSystemAdmin} />}
      </Card>
    </div>
  )
}
