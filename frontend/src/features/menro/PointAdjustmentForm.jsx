import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Button } from '../../components/ui/Button'
import { TextareaField, TextField } from '../../components/ui/inputs'
import { ConfirmDialog } from '../../components/ui/Modal'
import { Pagination } from '../../components/ui/navigation'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'

/**
 * Audited manual EcoPoints correction for a resident. The reason is stored
 * with the ledger entry and in the activity log.
 */
export function PointAdjustmentForm({ municipalityId }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [resident, setResident] = useState(null)
  const [values, setValues] = useState({ points: '', reason: '' })
  const [confirming, setConfirming] = useState(false)
  const [historyPage, setHistoryPage] = useState(1)
  const term = useDebouncedValue(search)

  const residents = useQuery({
    queryKey: ['menro', 'residents', municipalityId, term],
    queryFn: () => api.get('/menro/residents', { municipality_id: municipalityId, search: term || undefined }).then((response) => response.data),
    enabled: Boolean(municipalityId) && term.length >= 2 && !resident,
  })
  const recent = useQuery({
    queryKey: ['admin', 'point-adjustments', historyPage],
    queryFn: () => api.get('/admin/point-adjustments', { page: historyPage }),
    placeholderData: keepPreviousData,
  })

  const adjust = useMutation({
    mutationFn: () => api.post('/admin/point-adjustments', { user_id: resident.id, points: Number(values.points), reason: values.reason }),
    onSuccess: (response) => {
      toast.success(`Adjustment recorded. New balance: ${formatNumber(response.data.balance)}.`)
      queryClient.invalidateQueries({ queryKey: ['admin', 'point-adjustments'] })
      queryClient.invalidateQueries({ queryKey: ['leaderboard'] })
      setValues({ points: '', reason: '' })
      setResident(null)
      setSearch('')
      setConfirming(false)
      setHistoryPage(1)
    },
    onError: () => setConfirming(false),
  })

  return (
    <div className="space-y-4">
      {resident ? (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
          <div className="min-w-0 text-sm">
            <p className="font-semibold text-ink">{resident.name}</p>
            <p className="text-muted">
              {resident.barangay ? `Brgy. ${resident.barangay} · ` : ''}
              {formatNumber(resident.balance)} EcoPoints
            </p>
          </div>
          <Button variant="ghost" size="sm" onClick={() => setResident(null)}>
            Change
          </Button>
        </div>
      ) : (
        <div>
          <TextField label="Resident" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search by name or email" hint="Type at least two letters." />
          {residents.data?.length > 0 && (
            <ul className="mt-2 max-h-56 overflow-y-auto rounded-xl border border-line">
              {residents.data.map((item) => (
                <li key={item.id}>
                  <button type="button" onClick={() => setResident(item)} className="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-canvas">
                    <span className="min-w-0">
                      <span className="block truncate font-semibold">{item.name}</span>
                      <span className="block truncate text-xs text-muted">{item.barangay ?? 'No barangay'}</span>
                    </span>
                    <span className="tabular shrink-0 text-muted">{formatNumber(item.balance)} pts</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
          {term.length >= 2 && residents.data?.length === 0 && <p className="mt-2 text-sm text-muted">No residents match.</p>}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-[8rem_minmax(0,1fr)]">
        <TextField
          label="Points"
          type="number"
          min={-1000}
          max={1000}
          value={values.points}
          onChange={(event) => setValues({ ...values, points: event.target.value })}
          hint="Negative to deduct"
          error={adjust.error?.field?.('points')}
        />
        <TextareaField label="Reason" required rows={2} value={values.reason} onChange={(event) => setValues({ ...values, reason: event.target.value })} error={adjust.error?.field?.('reason')} />
      </div>
      <Button disabled={!resident || !values.points || values.reason.trim().length < 5} onClick={() => setConfirming(true)}>
        Record adjustment
      </Button>

      <ConfirmDialog
        open={confirming}
        onClose={() => setConfirming(false)}
        title="Record this adjustment?"
        message={`${Number(values.points) > 0 ? '+' : ''}${values.points} EcoPoints for ${resident?.name}. Adjustments are permanent ledger entries; correct mistakes with another adjustment.`}
        confirmLabel="Record adjustment"
        loading={adjust.isPending}
        onConfirm={() => adjust.mutate()}
      />

      {recent.data?.data.length > 0 && (
        <div>
          <h3 className="mb-2 text-sm font-semibold text-ink">Recent adjustments</h3>
          <ul className="divide-y divide-line text-sm">
            {recent.data.data.map((entry) => (
              <li key={entry.id} className="flex items-start justify-between gap-3 py-2">
                <span className="min-w-0">
                  <span className="block font-medium text-ink">{entry.user}</span>
                  <span className="block text-xs break-words text-muted">
                    {entry.reason} · by {entry.created_by ?? 'system'} · {formatDateTime(entry.created_at)}
                  </span>
                </span>
                <span className={`tabular shrink-0 font-semibold ${entry.points >= 0 ? 'text-brand-700' : 'text-danger-700'}`}>
                  {entry.points >= 0 ? '+' : ''}
                  {entry.points}
                </span>
              </li>
            ))}
          </ul>
          <Pagination meta={recent.data.meta} onPageChange={setHistoryPage} />
        </div>
      )}
    </div>
  )
}
