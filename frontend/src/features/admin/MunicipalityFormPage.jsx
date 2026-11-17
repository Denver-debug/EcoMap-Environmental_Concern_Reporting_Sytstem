import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Plus, Trash2, Upload } from 'lucide-react'
import { useCallback, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { LocationPicker } from '../../components/map/LocationPicker'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, FormError, Notice, PageLoader } from '../../components/ui/feedback'
import { Checkbox, SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { PageHeader } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api, toFormData } from '../../lib/api'
import { BarangayManager } from '../menro/BarangayManager'

const TIMEZONES = ['Asia/Manila', 'Asia/Singapore', 'Asia/Jakarta', 'UTC']

function GeographyAdder({ provinces, onClose }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [mode, setMode] = useState('district')
  const [values, setValues] = useState({ name: '', region: '', province_id: provinces[0]?.id ?? '' })

  const save = useMutation({
    mutationFn: () => (mode === 'province' ? api.post('/admin/provinces', { name: values.name, region: values.region || null }) : api.post('/admin/districts', { name: values.name, province_id: Number(values.province_id) })),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'geography'] })
      toast.success(`${mode === 'province' ? 'Province' : 'District'} added.`)
      onClose()
    },
  })

  return (
    <Modal
      open
      onClose={onClose}
      title="Add province or district"
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button loading={save.isPending} onClick={() => save.mutate()}>
            Add
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <SelectField
          label="Add a"
          value={mode}
          onChange={(event) => setMode(event.target.value)}
          options={[
            { value: 'district', label: 'District' },
            { value: 'province', label: 'Province' },
          ]}
        />
        {mode === 'district' && (
          <SelectField label="Province" value={values.province_id} onChange={(event) => setValues({ ...values, province_id: event.target.value })} options={provinces.map((item) => ({ value: item.id, label: item.name }))} />
        )}
        <TextField label="Name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={save.error?.field?.('name')} />
        {mode === 'province' && <TextField label="Region" value={values.region} onChange={(event) => setValues({ ...values, region: event.target.value })} />}
      </div>
    </Modal>
  )
}

function BoundaryUploader({ municipality }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({ geojson: '', source: municipality.boundary_source ?? '', verified: municipality.boundary_verified })
  const [file, setFile] = useState(null)
  const [removing, setRemoving] = useState(false)

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin', 'municipalities'] })
    queryClient.invalidateQueries({ queryKey: ['map-config'] })
  }

  const upload = useMutation({
    mutationFn: () =>
      api.post(
        `/admin/municipalities/${municipality.id}/boundary`,
        toFormData({ geojson: file ? undefined : values.geojson, file: file ?? undefined, source: values.source, verified: values.verified }),
      ),
    onSuccess: () => {
      refresh()
      toast.success('Boundary saved.')
      setValues((current) => ({ ...current, geojson: '' }))
      setFile(null)
    },
  })
  const remove = useMutation({
    mutationFn: () => api.delete(`/admin/municipalities/${municipality.id}/boundary`),
    onSuccess: () => {
      refresh()
      toast.success('Boundary removed.')
      setRemoving(false)
    },
  })

  return (
    <Card title="Municipal boundary" description="Import GeoJSON (Polygon or MultiPolygon, WGS 84). Reports are checked against it.">
      <div className="space-y-4">
        <p className="text-sm text-muted">
          {municipality.has_boundary
            ? `Current: ${municipality.boundary_verified ? 'verified' : 'illustrative'} boundary · ${municipality.boundary_source ?? 'source not recorded'}`
            : 'No boundary configured. Reports are checked against a radius around the map center.'}
        </p>
        <TextareaField
          label="GeoJSON"
          rows={4}
          value={values.geojson}
          disabled={Boolean(file)}
          onChange={(event) => setValues({ ...values, geojson: event.target.value })}
          placeholder='{"type": "Polygon", "coordinates": [...]}'
          error={upload.error?.field?.('geojson')}
        />
        <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-semibold text-brand-700">
          <Upload aria-hidden="true" className="size-4" />
          {file ? file.name : 'Or choose a .geojson file'}
          <input type="file" accept=".json,.geojson,application/json,application/geo+json" className="sr-only" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
        </label>
        <TextField label="Source" required value={values.source} onChange={(event) => setValues({ ...values, source: event.target.value })} placeholder="e.g. NAMRIA administrative boundary, 2025" error={upload.error?.field?.('source')} />
        <Checkbox
          label="This boundary comes from an official, verified source"
          description="Leave unchecked for illustrative outlines. The map labels unverified boundaries as illustrative."
          checked={values.verified}
          onChange={(event) => setValues({ ...values, verified: event.target.checked })}
        />
        <div className="flex flex-wrap gap-2">
          <Button loading={upload.isPending} disabled={!file && !values.geojson.trim()} onClick={() => upload.mutate()}>
            Save boundary
          </Button>
          {municipality.has_boundary && (
            <Button variant="danger-outline" icon={Trash2} onClick={() => setRemoving(true)}>
              Remove boundary
            </Button>
          )}
        </div>
      </div>
      <ConfirmDialog
        open={removing}
        onClose={() => setRemoving(false)}
        title="Remove boundary?"
        message="Report locations will be checked against the radius around the map center instead."
        confirmLabel="Remove"
        tone="danger"
        loading={remove.isPending}
        onConfirm={() => remove.mutate()}
      />
    </Card>
  )
}

function MunicipalityForm({ municipality, geography, onSaved }) {
  const editing = Boolean(municipality)
  const [adding, setAdding] = useState(false)
  const [values, setValues] = useState({
    province_id: municipality?.province?.id ?? geography.provinces[0]?.id ?? '',
    district_id: municipality?.district?.id ?? '',
    name: municipality?.name ?? '',
    psgc_code: municipality?.psgc_code ?? '',
    timezone: municipality?.timezone ?? 'Asia/Manila',
    center: municipality?.center ?? null,
    default_zoom: municipality?.default_zoom ?? 13,
    is_active: municipality?.is_active ?? false,
    is_demo: municipality?.is_demo ?? false,
    office: {
      name: municipality?.office?.name ?? '',
      email: municipality?.office?.email ?? '',
      phone: municipality?.office?.phone ?? '',
      address: municipality?.office?.address ?? '',
    },
    barangays: '',
  })

  const save = useMutation({
    mutationFn: () => {
      const body = {
        province_id: Number(values.province_id),
        district_id: values.district_id ? Number(values.district_id) : null,
        name: values.name,
        psgc_code: values.psgc_code || null,
        timezone: values.timezone,
        center_lat: values.center?.lat ?? null,
        center_lng: values.center?.lng ?? null,
        default_zoom: Number(values.default_zoom),
        is_active: values.is_active,
        is_demo: values.is_demo,
        office: { ...values.office, email: values.office.email || null, phone: values.office.phone || null, address: values.office.address || null },
        barangays: editing ? [] : values.barangays.split('\n').map((name) => name.trim()).filter(Boolean),
      }
      return editing ? api.put(`/admin/municipalities/${municipality.id}`, body) : api.post('/admin/municipalities', body)
    },
    onSuccess: (response) => onSaved(response.data),
  })

  const fieldError = (name) => save.error?.field?.(name)
  const province = geography.provinces.find((item) => item.id === Number(values.province_id))
  const handleCenter = useCallback((position) => setValues((current) => ({ ...current, center: position })), [])

  return (
    <form
      noValidate
      onSubmit={(event) => {
        event.preventDefault()
        save.mutate()
      }}
      className="space-y-5"
    >
      <FormError error={save.error} />
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <Card title="Municipality" actions={<Button variant="ghost" size="sm" icon={Plus} onClick={() => setAdding(true)}>Province / district</Button>}>
          <div className="space-y-4">
            <TextField label="Name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={fieldError('name')} />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <SelectField
                label="Province"
                required
                value={values.province_id}
                onChange={(event) => setValues({ ...values, province_id: event.target.value, district_id: '' })}
                options={geography.provinces.map((item) => ({ value: item.id, label: item.name }))}
                error={fieldError('province_id')}
              />
              <SelectField
                label="District"
                placeholder="No district"
                value={values.district_id}
                onChange={(event) => setValues({ ...values, district_id: event.target.value })}
                options={(province?.districts ?? []).map((item) => ({ value: item.id, label: item.name }))}
                error={fieldError('district_id')}
              />
              <TextField label="PSGC code" value={values.psgc_code} onChange={(event) => setValues({ ...values, psgc_code: event.target.value })} error={fieldError('psgc_code')} />
              <SelectField label="Timezone" value={values.timezone} onChange={(event) => setValues({ ...values, timezone: event.target.value })} options={TIMEZONES.map((zone) => ({ value: zone, label: zone }))} error={fieldError('timezone')} />
            </div>
            <Checkbox
              label="Active"
              description="Active municipalities accept registrations and reports. Deactivating keeps every historical record."
              checked={values.is_active}
              onChange={(event) => setValues({ ...values, is_active: event.target.checked })}
            />
            <Checkbox label="Demonstration tenant" description="Labels this municipality's data as demonstration data." checked={values.is_demo} onChange={(event) => setValues({ ...values, is_demo: event.target.checked })} />
          </div>
        </Card>

        <Card title="MENRO office">
          <div className="space-y-4">
            <TextField label="Office name" required value={values.office.name} onChange={(event) => setValues({ ...values, office: { ...values.office, name: event.target.value } })} error={fieldError('office.name')} placeholder={`MENRO ${values.name}`} />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <TextField label="Email" type="email" value={values.office.email} onChange={(event) => setValues({ ...values, office: { ...values.office, email: event.target.value } })} error={fieldError('office.email')} />
              <TextField label="Phone" type="tel" value={values.office.phone} onChange={(event) => setValues({ ...values, office: { ...values.office, phone: event.target.value } })} error={fieldError('office.phone')} />
            </div>
            <TextField label="Address" value={values.office.address} onChange={(event) => setValues({ ...values, office: { ...values.office, address: event.target.value } })} />
            {!editing && (
              <TextareaField
                label="Barangays"
                rows={6}
                value={values.barangays}
                onChange={(event) => setValues({ ...values, barangays: event.target.value })}
                hint="One per line. Use official names; you can add or edit barangays later."
                error={fieldError('barangays')}
              />
            )}
          </div>
        </Card>
      </div>

      <Card title="Map center" description="Tap the map to set where municipal maps open. Leave empty until a reliable point is known.">
        <div className="space-y-4">
          <LocationPicker
            purpose="center"
            config={{ name: values.name || 'Municipality', center: values.center, default_zoom: Number(values.default_zoom) }}
            label="Map center"
            value={values.center}
            onChange={handleCenter}
            error={fieldError('center_lat')}
          />
          <div className="flex flex-wrap items-end gap-4">
            <TextField label="Default zoom" type="number" min={5} max={18} value={values.default_zoom} onChange={(event) => setValues({ ...values, default_zoom: event.target.value })} error={fieldError('default_zoom')} className="w-32" />
            {values.center && (
              <Button variant="ghost" size="sm" onClick={() => setValues({ ...values, center: null })}>
                Clear center
              </Button>
            )}
          </div>
        </div>
      </Card>

      <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <Button variant="secondary" to="/admin/municipalities">
          Cancel
        </Button>
        <Button type="submit" loading={save.isPending}>
          {editing ? 'Save municipality' : 'Onboard municipality'}
        </Button>
      </div>

      {adding && <GeographyAdder provinces={geography.provinces} onClose={() => setAdding(false)} />}
    </form>
  )
}

export function MunicipalityFormPage() {
  const { id } = useParams()
  const editing = Boolean(id)
  useDocumentTitle(editing ? 'Configure municipality' : 'Onboard municipality')
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()

  const geography = useQuery({ queryKey: ['admin', 'geography'], queryFn: () => api.get('/admin/geography').then((response) => response.data) })
  const municipality = useQuery({
    queryKey: ['admin', 'municipalities', Number(id)],
    queryFn: () => api.get(`/admin/municipalities/${id}`).then((response) => response.data),
    enabled: editing,
  })

  if (geography.isLoading || (editing && municipality.isLoading)) return <PageLoader />
  if (geography.isError) return <ErrorState error={geography.error} onRetry={geography.refetch} />
  if (editing && municipality.isError) return <ErrorState error={municipality.error} onRetry={municipality.refetch} />

  return (
    <div className="space-y-5">
      <Link to="/admin/municipalities" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Municipalities
      </Link>
      <PageHeader
        title={editing ? municipality.data.name : 'Onboard a municipality'}
        subtitle={editing ? 'Configuration, office, map, boundary, and barangays' : 'Create the municipality and its MENRO office. Assign staff from Users & roles afterward.'}
      />
      {!editing && (
        <Notice tone="info">
          No code changes are needed: once active, residents can register, report, and see this municipality on maps, and its office can be staffed.
        </Notice>
      )}

      <MunicipalityForm
        key={municipality.data?.id ?? 'new'}
        municipality={municipality.data}
        geography={geography.data}
        onSaved={(saved) => {
          queryClient.invalidateQueries({ queryKey: ['admin'] })
          queryClient.invalidateQueries({ queryKey: ['municipalities'] })
          queryClient.invalidateQueries({ queryKey: ['map-config'] })
          queryClient.invalidateQueries({ queryKey: ['me'] })
          toast.success(editing ? 'Municipality saved.' : `${saved.name} onboarded.`)
          if (!editing) navigate(`/admin/municipalities/${saved.id}`)
        }}
      />

      {editing && (
        <>
          <BoundaryUploader key={`${municipality.data.id}-${municipality.data.has_boundary}`} municipality={municipality.data} />
          <BarangayManager municipalityId={municipality.data.id} />
        </>
      )}
    </div>
  )
}
