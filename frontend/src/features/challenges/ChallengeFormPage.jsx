import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowLeft, Lock } from 'lucide-react'
import { useMemo, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, FormError, Notice, PageLoader } from '../../components/ui/feedback'
import { Checkbox, SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatNumber, fromLocalInput, toLocalInput } from '../../lib/format'
import { barangaysQuery, categoriesQuery, municipalitiesQuery } from '../../lib/queries'
import { CHALLENGE_DEFAULTS, CHALLENGE_METRICS, CHALLENGE_TYPES, CONTEST_ENTRANTS, REPORT_METRICS, SCORING_METHODS } from '../../lib/status'

/** Photo contests count entries and are judged; nothing else is. */
function metricOptions(type) {
  return CHALLENGE_METRICS.filter((metric) => (type === 'photo_contest') === (metric.value === 'contest_entries'))
}

function scoringOptions(type) {
  return SCORING_METHODS.filter((method) => (type === 'photo_contest') === (method.value === 'judged'))
}

function initialValues(challenge, municipalityId, timeZone) {
  if (challenge) {
    return {
      title: challenge.title,
      description: challenge.description,
      instructions: challenge.instructions ?? '',
      type: challenge.type.value,
      scope: challenge.scope.value,
      municipality_id: challenge.municipality_id ?? '',
      barangay_ids: challenge.barangays?.map((item) => item.id) ?? [],
      category_ids: challenge.categories?.map((item) => item.id) ?? [],
      starts_local: toLocalInput(challenge.starts_at, timeZone),
      ends_local: toLocalInput(challenge.ends_at, timeZone),
      requires_enrollment: challenge.requires_enrollment,
      metric: challenge.metric.value,
      target_value: challenge.target_value,
      scoring_method: challenge.scoring_method.value,
      reward_points: challenge.reward_points,
      reward_badge_id: challenge.reward_badge?.id ?? '',
      max_rewarded_participants: challenge.max_rewarded_participants ?? '',
      per_user_daily_cap: challenge.per_user_daily_cap ?? '',
      entrant_type: challenge.entrant_type?.value ?? 'individual',
      entry_limit: challenge.entry_limit ?? 1,
    }
  }

  const start = new Date(Date.now() + 86400000)
  start.setMinutes(0, 0, 0)
  const end = new Date(start.getTime() + 30 * 86400000)

  return {
    title: '',
    description: '',
    instructions: '',
    type: 'verified_reporting',
    scope: 'municipality',
    municipality_id: municipalityId ?? '',
    barangay_ids: [],
    category_ids: [],
    starts_local: toLocalInput(start, timeZone),
    ends_local: toLocalInput(end, timeZone),
    requires_enrollment: false,
    metric: 'verified_reports',
    target_value: 3,
    scoring_method: 'goal_completion',
    reward_points: 50,
    reward_badge_id: '',
    max_rewarded_participants: '',
    per_user_daily_cap: '',
    entrant_type: 'individual',
    entry_limit: 1,
  }
}

function CheckboxChips({ legend, options, selected, onChange, disabled, error }) {
  return (
    <fieldset className="min-w-0" disabled={disabled}>
      <legend className="text-sm font-medium text-ink">{legend}</legend>
      <div className="mt-2 flex max-h-56 flex-wrap gap-2 overflow-y-auto">
        {options.map((option) => {
          const checked = selected.includes(option.value)
          return (
            <label
              key={option.value}
              className={clsx(
                'inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full px-3 text-sm ring-1 ring-inset has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500',
                checked ? 'bg-brand-50 font-semibold text-brand-800 ring-brand-200' : 'bg-surface text-ink-soft ring-line-strong',
                disabled && 'cursor-not-allowed opacity-60',
              )}
            >
              <input
                type="checkbox"
                className="sr-only"
                checked={checked}
                onChange={() => onChange(checked ? selected.filter((value) => value !== option.value) : [...selected, option.value])}
              />
              {option.label}
            </label>
          )
        })}
      </div>
      {error && <p className="mt-1.5 text-xs font-medium text-danger-700">{error}</p>}
    </fieldset>
  )
}

function RulesPreview({ values, categories, barangays }) {
  const metric = CHALLENGE_METRICS.find((item) => item.value === values.metric)?.label ?? ''
  const contest = values.type === 'photo_contest'
  const scoring = SCORING_METHODS.find((item) => item.value === values.scoring_method)?.label ?? ''
  const filters = [
    values.category_ids.length && `only ${categories.filter((item) => values.category_ids.includes(item.id)).map((item) => item.name).join(', ')}`,
    values.scope === 'barangay' && values.barangay_ids.length && `in ${barangays.filter((item) => values.barangay_ids.includes(item.id)).map((item) => item.name).join(', ')}`,
  ].filter(Boolean)

  return (
    <Card title="Preview" description="How residents will see the rules">
      <p className="eyebrow">{CHALLENGE_TYPES.find((item) => item.value === values.type)?.label}</p>
      <h3 className="mt-1 text-lg font-semibold break-words">{values.title || 'Untitled challenge'}</h3>
      <p className="mt-1 text-sm break-words whitespace-pre-line text-muted">{values.description || 'Add a description residents will understand.'}</p>
      <ul className="mt-4 list-disc space-y-1.5 pl-5 text-sm text-ink-soft">
        {contest ? (
          <li>
            {values.entrant_type === 'barangay' ? 'Each barangay account' : 'Each resident'} submits up to {formatNumber(values.entry_limit || 1)}{' '}
            {Number(values.entry_limit) === 1 ? 'photo' : 'photos'}; MENRO approves them and picks {values.max_rewarded_participants || 3} winners at the end.
          </li>
        ) : (
          <li>
            Target: {formatNumber(values.target_value || 0)} {metric.toLowerCase()}
            {filters.length ? ` (${filters.join('; ')})` : ''}.
          </li>
        )}
        <li>{scoring}.</li>
        <li>
          Reward: {Number(values.reward_points) > 0 ? `+${formatNumber(values.reward_points)} EcoPoints` : 'recognition only'}
          {contest ? ' for each winner' : values.max_rewarded_participants ? `, first ${values.max_rewarded_participants} participants` : ''}.
        </li>
        {!contest && <li>{values.requires_enrollment ? 'Residents must enroll before anything counts.' : 'Progress counts automatically.'}</li>}
        {!contest && values.per_user_daily_cap && <li>Up to {values.per_user_daily_cap} per resident per day count.</li>}
        <li>{contest ? 'Only entries MENRO approves can win.' : 'Only records MENRO verifies or approves count. Progress is calculated by the server.'}</li>
      </ul>
    </Card>
  )
}

export function ChallengeFormPage({ basePath }) {
  const { id } = useParams()
  const editing = Boolean(id)
  useDocumentTitle(editing ? 'Edit challenge' : 'New challenge')
  const { user } = useAuth()
  const { municipality } = useStaffMunicipality()
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()
  const isSystemAdmin = Boolean(user?.abilities?.manage_platform)

  const challenge = useQuery({
    queryKey: ['manage', 'challenge', Number(id)],
    queryFn: () => api.get(`/manage/challenges/${id}`).then((response) => response.data),
    enabled: editing,
  })

  if (editing && challenge.isLoading) return <PageLoader label="Loading challenge" />
  if (editing && challenge.isError) return <ErrorState error={challenge.error} onRetry={challenge.refetch} />

  return (
    <ChallengeForm
      key={challenge.data?.updated_at ?? 'new'}
      basePath={basePath}
      challenge={challenge.data}
      municipality={municipality}
      isSystemAdmin={isSystemAdmin}
      onSaved={(saved) => {
        queryClient.invalidateQueries({ queryKey: ['manage'] })
        toast.success(editing ? 'Challenge updated. The change is recorded in its revision history.' : 'Draft created. Publish it when ready.')
        navigate(`${basePath}/${saved.id}`)
      }}
    />
  )
}

function ChallengeForm({ basePath, challenge, municipality, isSystemAdmin, onSaved }) {
  const editing = Boolean(challenge)
  const rulesLocked = editing && !challenge.permissions.rules_editable
  const [values, setValues] = useState(() => initialValues(challenge, municipality?.id, municipality?.timezone))
  const initial = useMemo(() => initialValues(challenge, municipality?.id, municipality?.timezone), [challenge, municipality])

  const municipalities = useQuery({ ...municipalitiesQuery(), enabled: isSystemAdmin })
  const municipalityId = values.scope === 'platform' ? null : values.municipality_id || municipality?.id
  const selectedMunicipality = (municipalities.data ?? []).find((item) => item.id === Number(municipalityId)) ?? municipality
  const timeZone = selectedMunicipality?.timezone ?? 'Asia/Manila'
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(municipalityId))
  const badges = useQuery({ queryKey: ['admin', 'badges'], queryFn: () => api.get('/admin/badges').then((response) => response.data) })

  const save = useMutation({
    mutationFn: () => {
      const body = {
        title: values.title,
        description: values.description,
        instructions: values.instructions || null,
        type: values.type,
        scope: values.scope,
        municipality_id: values.scope === 'platform' ? null : Number(municipalityId) || null,
        barangay_ids: values.scope === 'barangay' ? values.barangay_ids : [],
        category_ids: REPORT_METRICS.includes(values.metric) ? values.category_ids : [],
        // Unchanged schedule fields are sent exactly as stored so a live
        // challenge's locked start is not seen as edited.
        starts_at: editing && values.starts_local === initial.starts_local ? challenge.starts_at : fromLocalInput(values.starts_local, timeZone),
        ends_at: editing && values.ends_local === initial.ends_local ? challenge.ends_at : fromLocalInput(values.ends_local, timeZone),
        requires_enrollment: values.requires_enrollment,
        metric: values.metric,
        target_value: Number(values.target_value),
        scoring_method: values.scoring_method,
        reward_points: Number(values.reward_points),
        reward_badge_id: values.reward_badge_id ? Number(values.reward_badge_id) : null,
        max_rewarded_participants: values.max_rewarded_participants ? Number(values.max_rewarded_participants) : null,
        per_user_daily_cap: values.per_user_daily_cap ? Number(values.per_user_daily_cap) : null,
        entrant_type: values.type === 'photo_contest' ? values.entrant_type : 'individual',
        entry_limit: values.type === 'photo_contest' ? Number(values.entry_limit) || 1 : null,
      }
      return editing ? api.put(`/manage/challenges/${challenge.id}`, body) : api.post('/manage/challenges', body)
    },
    onSuccess: (response) => onSaved(response.data),
  })

  const fieldError = (name) => save.error?.field?.(name)
  const contest = values.type === 'photo_contest'
  const countsReports = REPORT_METRICS.includes(values.metric)
  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value }))

  const scopeOptions = [
    ...(isSystemAdmin ? [{ value: 'platform', label: 'All participating municipalities' }] : []),
    { value: 'municipality', label: 'One municipality' },
    { value: 'barangay', label: 'Selected barangays' },
  ]

  return (
    <div className="space-y-5">
      <Link to={editing ? `${basePath}/${challenge.id}` : basePath} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        {editing ? 'Back to challenge' : 'Challenge management'}
      </Link>
      <PageHeader title={editing ? `Edit · ${challenge.title}` : 'New challenge'} subtitle="Every field is validated on the server. Drafts are not visible to residents." />

      {rulesLocked && (
        <Notice tone="attention" icon={Lock} title="Rules are locked while this challenge is live">
          You can edit the text and extend the end date. To change the target, scope, or rewards, duplicate the challenge and publish the new version.
        </Notice>
      )}

      <form
        noValidate
        onSubmit={(event) => {
          event.preventDefault()
          save.mutate()
        }}
        className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]"
      >
        <div className="min-w-0 space-y-5">
          <FormError error={save.error} />
          {fieldError('status') && <Notice tone="danger">{fieldError('status')}</Notice>}

          <Card title="Details">
            <div className="space-y-4">
              <TextField label="Title" required maxLength={160} value={values.title} onChange={set('title')} error={fieldError('title')} />
              <TextareaField label="Description" required rows={3} value={values.description} onChange={set('description')} error={fieldError('description')} />
              <TextareaField label="Instructions" rows={3} value={values.instructions} onChange={set('instructions')} error={fieldError('instructions')} hint="How residents take part." />
            </div>
          </Card>

          <Card title="Type & scope">
            <fieldset disabled={rulesLocked} className="space-y-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <SelectField
                  label="Challenge type"
                  required
                  value={values.type}
                  onChange={(event) => setValues((current) => ({ ...current, type: event.target.value, ...CHALLENGE_DEFAULTS[event.target.value] }))}
                  options={CHALLENGE_TYPES}
                  error={fieldError('type')}
                />
                <SelectField label="Scope" required value={values.scope} onChange={set('scope')} options={scopeOptions} error={fieldError('scope')} />
              </div>
              {values.scope !== 'platform' && isSystemAdmin && (
                <SelectField
                  label="Municipality"
                  required
                  placeholder="Select municipality"
                  value={values.municipality_id}
                  onChange={(event) => setValues((current) => ({ ...current, municipality_id: event.target.value, barangay_ids: [] }))}
                  options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                  error={fieldError('municipality_id')}
                />
              )}
              {values.scope !== 'platform' && !isSystemAdmin && <p className="text-sm text-muted">Municipality: {municipality?.name}</p>}
              {values.scope === 'barangay' && (
                <CheckboxChips
                  legend="Barangays"
                  options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                  selected={values.barangay_ids}
                  onChange={(next) => setValues((current) => ({ ...current, barangay_ids: next }))}
                  disabled={rulesLocked}
                  error={fieldError('barangay_ids') ?? fieldError('barangay_ids.0')}
                />
              )}
              {countsReports && (
                <CheckboxChips
                  legend="Count only these categories (optional)"
                  options={(categories.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                  selected={values.category_ids}
                  onChange={(next) => setValues((current) => ({ ...current, category_ids: next }))}
                  disabled={rulesLocked}
                  error={fieldError('category_ids')}
                />
              )}
              {contest && (
                <SelectField
                  label="Who enters"
                  value={values.entrant_type}
                  onChange={set('entrant_type')}
                  options={CONTEST_ENTRANTS}
                  hint={values.entrant_type === 'barangay' ? 'Only barangay accounts can submit entries, one set per barangay.' : undefined}
                  error={fieldError('entrant_type')}
                />
              )}
            </fieldset>
          </Card>

          <Card title="Schedule" description={`Times are in ${timeZone}.`}>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <TextField label="Starts" type="datetime-local" required disabled={rulesLocked} value={values.starts_local} onChange={set('starts_local')} error={fieldError('starts_at')} />
              <TextField label="Ends" type="datetime-local" required value={values.ends_local} onChange={set('ends_local')} error={fieldError('ends_at')} hint={rulesLocked ? 'Can be extended, not shortened.' : undefined} />
            </div>
          </Card>

          <Card title="Goal & rewards">
            <fieldset disabled={rulesLocked} className="space-y-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <SelectField label="What counts" required value={values.metric} onChange={set('metric')} options={metricOptions(values.type)} error={fieldError('metric')} />
                {contest ? (
                  <TextField label="Entries per entrant" type="number" min={1} max={10} required value={values.entry_limit} onChange={set('entry_limit')} error={fieldError('entry_limit')} />
                ) : (
                  <TextField label="Target" type="number" min={1} max={1000} required value={values.target_value} onChange={set('target_value')} error={fieldError('target_value')} />
                )}
                <SelectField label="Scoring" required value={values.scoring_method} onChange={set('scoring_method')} options={scoringOptions(values.type)} error={fieldError('scoring_method')} className="sm:col-span-2" />
                <TextField label="Reward EcoPoints" type="number" min={0} max={1000} required value={values.reward_points} onChange={set('reward_points')} error={fieldError('reward_points')} />
                <SelectField
                  label="Reward badge"
                  placeholder="No badge"
                  value={values.reward_badge_id}
                  onChange={set('reward_badge_id')}
                  options={(badges.data ?? []).filter((badge) => badge.is_active).map((badge) => ({ value: badge.id, label: badge.name }))}
                  error={fieldError('reward_badge_id')}
                />
                <TextField
                  label={contest ? 'Number of winners' : 'Reward limit'}
                  type="number"
                  min={1}
                  max={contest ? 10 : undefined}
                  value={values.max_rewarded_participants}
                  onChange={set('max_rewarded_participants')}
                  hint={contest ? 'MENRO names up to this many winners (default 3)' : values.scoring_method === 'ranked_individual' ? 'Top participants rewarded (default 3)' : 'Optional: first N participants'}
                  error={fieldError('max_rewarded_participants')}
                />
                {!contest && (
                  <TextField label="Daily cap per resident" type="number" min={1} max={50} value={values.per_user_daily_cap} onChange={set('per_user_daily_cap')} hint="Optional anti-spam limit" error={fieldError('per_user_daily_cap')} />
                )}
              </div>
              {!contest && <Checkbox label="Residents must enroll before anything counts" checked={values.requires_enrollment} onChange={set('requires_enrollment')} />}
            </fieldset>
          </Card>

          <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button variant="secondary" to={editing ? `${basePath}/${challenge.id}` : basePath}>
              Cancel
            </Button>
            <Button type="submit" loading={save.isPending}>
              {editing ? 'Save changes' : 'Save draft'}
            </Button>
          </div>
        </div>

        <div className="min-w-0 xl:sticky xl:top-20 xl:self-start">
          <RulesPreview values={values} categories={categories.data ?? []} barangays={barangays.data ?? []} />
        </div>
      </form>
    </div>
  )
}
