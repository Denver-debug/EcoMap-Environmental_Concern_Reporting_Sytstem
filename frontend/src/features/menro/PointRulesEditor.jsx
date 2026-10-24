import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Button } from '../../components/ui/Button'
import { SkeletonList } from '../../components/ui/feedback'
import { Checkbox, TextField } from '../../components/ui/inputs'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'

function RuleRow({ rule, municipalityId, editable }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({ points: rule.points ?? rule.effective_points, is_active: rule.is_active ?? true })

  const save = useMutation({
    mutationFn: () => api.put('/admin/point-rules', { municipality_id: municipalityId ?? null, event: rule.event, points: Number(values.points), is_active: values.is_active }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'point-rules'] })
      queryClient.invalidateQueries({ queryKey: ['map-config'] })
      toast.success('Point rule saved. It applies to future events only.')
    },
  })

  return (
    <li className="grid grid-cols-1 gap-3 rounded-xl border border-line p-3 sm:grid-cols-[minmax(0,1fr)_7rem_auto_auto] sm:items-end">
      <div className="min-w-0">
        <p className="text-sm font-semibold text-ink">{rule.label}</p>
        <p className="text-xs text-muted">
          Effective now: {rule.effective_points} points{rule.configured ? '' : ' (default)'}
        </p>
      </div>
      <TextField
        label="Points"
        type="number"
        min={0}
        max={500}
        disabled={!editable}
        value={values.points}
        onChange={(event) => setValues({ ...values, points: event.target.value })}
        error={save.error?.field?.('points')}
      />
      <Checkbox label="Active" disabled={!editable} checked={values.is_active} onChange={(event) => setValues({ ...values, is_active: event.target.checked })} />
      {editable && (
        <Button size="sm" variant="secondary" loading={save.isPending} onClick={() => save.mutate()}>
          Save
        </Button>
      )}
    </li>
  )
}

/**
 * EcoPoints rules. Platform defaults (system administrators) and
 * per-municipality overrides (MENRO administrators for their own office).
 * Changes never rewrite past ledger entries.
 */
export function PointRulesEditor({ municipalityId, showPlatform = false }) {
  const rules = useQuery({
    queryKey: ['admin', 'point-rules'],
    queryFn: () => api.get('/admin/point-rules').then((response) => response.data),
  })

  if (rules.isLoading) return <SkeletonList rows={2} />

  const data = rules.data
  const municipal = municipalityId ? data?.municipalities.find((item) => item.id === municipalityId) : null

  return (
    <div className="space-y-5">
      {showPlatform && (
        <section>
          <h3 className="mb-2 text-sm font-semibold text-ink">Platform defaults</h3>
          <ul className="space-y-2">
            {data.platform.map((rule) => (
              <RuleRow key={`platform-${rule.event}`} rule={rule} editable={data.can_edit_platform} />
            ))}
          </ul>
        </section>
      )}
      {municipal && (
        <section>
          <h3 className="mb-2 text-sm font-semibold text-ink">{municipal.name} overrides</h3>
          <ul className="space-y-2">
            {municipal.rules.map((rule) => (
              <RuleRow key={`${municipal.id}-${rule.event}`} rule={rule} municipalityId={municipal.id} editable />
            ))}
          </ul>
        </section>
      )}
    </div>
  )
}
