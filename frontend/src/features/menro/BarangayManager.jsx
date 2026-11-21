import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Landmark, Pencil, Plus, UserPlus } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { FormError, SkeletonList } from '../../components/ui/feedback'
import { Checkbox, TextareaField, TextField } from '../../components/ui/inputs'
import { Modal } from '../../components/ui/Modal'
import { Pagination, SearchInput } from '../../components/ui/navigation'
import { usePagedList } from '../../hooks/usePagedList'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'

function BarangayEditor({ barangay, onClose }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({
    name: barangay.name,
    psgc_code: barangay.psgc_code ?? '',
    centroid_lat: barangay.centroid?.lat ?? '',
    centroid_lng: barangay.centroid?.lng ?? '',
    is_active: barangay.is_active,
    boundary_geojson: '',
  })

  const save = useMutation({
    mutationFn: () =>
      api.put(`/admin/barangays/${barangay.id}`, {
        ...values,
        psgc_code: values.psgc_code || null,
        centroid_lat: values.centroid_lat === '' ? null : Number(values.centroid_lat),
        centroid_lng: values.centroid_lng === '' ? null : Number(values.centroid_lng),
        boundary_geojson: values.boundary_geojson || null,
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'barangays'] })
      queryClient.invalidateQueries({ queryKey: ['barangays'] })
      queryClient.invalidateQueries({ queryKey: ['map-config'] })
      toast.success('Barangay updated.')
      onClose()
    },
  })

  const fieldError = (name) => save.error?.field?.(name)

  return (
    <Modal
      open
      onClose={onClose}
      title={`Edit ${barangay.name}`}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button loading={save.isPending} onClick={() => save.mutate()}>
            Save barangay
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <TextField label="Name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={fieldError('name')} />
        <TextField label="PSGC code" value={values.psgc_code} onChange={(event) => setValues({ ...values, psgc_code: event.target.value })} error={fieldError('psgc_code')} />
        <div className="grid grid-cols-2 gap-3">
          <TextField label="Centroid latitude" inputMode="decimal" value={values.centroid_lat} onChange={(event) => setValues({ ...values, centroid_lat: event.target.value })} error={fieldError('centroid_lat')} />
          <TextField label="Centroid longitude" inputMode="decimal" value={values.centroid_lng} onChange={(event) => setValues({ ...values, centroid_lng: event.target.value })} error={fieldError('centroid_lng')} />
        </div>
        <TextareaField
          label="Boundary (GeoJSON, optional)"
          rows={3}
          value={values.boundary_geojson}
          onChange={(event) => setValues({ ...values, boundary_geojson: event.target.value })}
          hint={barangay.has_boundary ? 'A boundary is configured. Paste a new Polygon or MultiPolygon to replace it.' : 'Paste a Polygon or MultiPolygon from a verified source.'}
          error={fieldError('boundary_geojson')}
        />
        <Checkbox
          label="Active"
          description="Inactive barangays are hidden from new reports but keep their history."
          checked={values.is_active}
          onChange={(event) => setValues({ ...values, is_active: event.target.checked })}
        />
      </div>
    </Modal>
  )
}

/**
 * The accounts that represent a barangay, and a form to invite another.
 * The person chooses their own password from the emailed invitation.
 */
function BarangayAccounts({ barangay, onClose }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({ name: '', email: '', phone: '' })
  const officials = barangay.officials ?? []

  const create = useMutation({
    mutationFn: () =>
      api.post('/admin/users', {
        ...values,
        phone: values.phone || null,
        role: 'barangay_official',
        municipality_id: barangay.municipality_id,
        barangay_id: barangay.id,
      }),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'barangays'] })
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.success(`Barangay account created. We emailed ${response.data.email} an invitation to choose a password.`)
      onClose()
    },
  })
  const fieldError = (name) => create.error?.field?.(name)

  return (
    <Modal
      open
      onClose={onClose}
      title={`Barangay ${barangay.name} accounts`}
      description="A barangay account posts the barangay's clean-ups, enters barangay contests, and follows its standing. It cannot see private report details."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Close
          </Button>
          <Button icon={UserPlus} loading={create.isPending} onClick={() => create.mutate()} disabled={!values.name.trim() || !values.email.trim()}>
            Create account
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {officials.length ? (
          <ul className="space-y-2">
            {officials.map((official) => (
              <li key={official.id} className="flex items-center justify-between gap-3 rounded-lg bg-canvas-raised px-3 py-2 text-sm">
                <span className="min-w-0">
                  <span className="block truncate font-semibold">{official.name}</span>
                  <span className="block truncate text-xs text-muted">{official.email}</span>
                </span>
                {official.invitation_pending ? <Badge tone="attention">Invitation sent</Badge> : official.status !== 'active' ? <Badge tone="danger">Suspended</Badge> : <Badge tone="success">Active</Badge>}
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted">No account represents this barangay yet.</p>
        )}

        <div className="space-y-3 border-t border-line pt-4">
          <h3 className="text-sm font-semibold">Add an account</h3>
          <FormError error={create.error?.status === 403 ? create.error : null} />
          <TextField label="Name" required placeholder="e.g. Barangay captain or council" value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={fieldError('name')} />
          <TextField label="Email" type="email" required value={values.email} onChange={(event) => setValues({ ...values, email: event.target.value })} error={fieldError('email')} />
          <TextField label="Mobile number" type="tel" value={values.phone} onChange={(event) => setValues({ ...values, phone: event.target.value })} error={fieldError('phone')} />
          {fieldError('barangay_id') && <p className="text-xs font-medium text-danger-700">{fieldError('barangay_id')}</p>}
        </div>
      </div>
    </Modal>
  )
}

/**
 * Barangay list for one municipality with bulk add and edit. Barangays are
 * deactivated rather than deleted so historical reports stay intact.
 */
export function BarangayManager({ municipalityId }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [adding, setAdding] = useState(false)
  const [names, setNames] = useState('')
  const [editing, setEditing] = useState(null)
  const [accounts, setAccounts] = useState(null)

  const barangays = useQuery({
    queryKey: ['admin', 'barangays', municipalityId],
    queryFn: () => api.get(`/admin/municipalities/${municipalityId}/barangays`).then((response) => response.data),
    enabled: Boolean(municipalityId),
  })

  const add = useMutation({
    mutationFn: () => api.post(`/admin/municipalities/${municipalityId}/barangays`, { names: names.split('\n').map((name) => name.trim()).filter(Boolean) }),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'barangays'] })
      queryClient.invalidateQueries({ queryKey: ['barangays'] })
      toast.success(`${response.meta.created} barangays added.`)
      setNames('')
      setAdding(false)
    },
  })

  const list = (barangays.data ?? []).filter((item) => item.name.toLowerCase().includes(search.toLowerCase()))
  // Twelve fills the one-, two-, and three-column grids evenly.
  const paged = usePagedList(list, 12)

  return (
    <Card
      title="Barangays"
      description={`${formatNumber(barangays.data?.length ?? 0)} configured`}
      actions={
        <Button size="sm" icon={Plus} onClick={() => setAdding(true)}>
          Add barangays
        </Button>
      }
    >
      <SearchInput
        label="Filter barangays"
        value={search}
        onChange={(value) => {
          setSearch(value)
          paged.setPage(1)
        }}
        className="mb-3 max-w-sm"
      />
      {barangays.isLoading ? (
        <SkeletonList rows={4} />
      ) : (
        <>
          <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {paged.items.map((barangay) => (
              <li key={barangay.id} className="flex items-center gap-2 rounded-lg border border-line px-3 py-2">
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-semibold text-ink">{barangay.name}</span>
                  <span className="block text-xs text-muted">
                    {formatNumber(barangay.concerns_count ?? 0)} reports
                    {barangay.has_boundary ? ' · boundary set' : ''}
                    {` · ${formatNumber(barangay.officials?.length ?? 0)} ${barangay.officials?.length === 1 ? 'account' : 'accounts'}`}
                  </span>
                </span>
                {!barangay.is_active && <Badge>Inactive</Badge>}
                <button type="button" onClick={() => setAccounts(barangay)} className="inline-flex size-9 shrink-0 items-center justify-center rounded-md text-muted hover:bg-canvas hover:text-ink" aria-label={`Accounts of ${barangay.name}`}>
                  <Landmark aria-hidden="true" className="size-4" />
                </button>
                <button type="button" onClick={() => setEditing(barangay)} className="inline-flex size-9 shrink-0 items-center justify-center rounded-md text-muted hover:bg-canvas hover:text-ink" aria-label={`Edit ${barangay.name}`}>
                  <Pencil aria-hidden="true" className="size-4" />
                </button>
              </li>
            ))}
          </ul>
          <Pagination meta={paged.meta} onPageChange={paged.setPage} />
        </>
      )}

      <Modal
        open={adding}
        onClose={() => setAdding(false)}
        title="Add barangays"
        description="One name per line. Names that already exist are skipped."
        footer={
          <>
            <Button variant="secondary" onClick={() => setAdding(false)}>
              Cancel
            </Button>
            <Button loading={add.isPending} onClick={() => add.mutate()} disabled={!names.trim()}>
              Add barangays
            </Button>
          </>
        }
      >
        <TextareaField label="Barangay names" rows={8} value={names} onChange={(event) => setNames(event.target.value)} error={add.error?.field?.('names') ?? add.error?.field?.('names.0')} />
      </Modal>

      {editing && <BarangayEditor barangay={editing} onClose={() => setEditing(null)} />}
      {accounts && <BarangayAccounts barangay={accounts} onClose={() => setAccounts(null)} />}
    </Card>
  )
}
