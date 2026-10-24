import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { TextField } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { coverageLabel } from '../../lib/map'
import { mapConfigQuery } from '../../lib/queries'
import { BarangayManager } from './BarangayManager'

function OfficeForm({ office, municipalityId }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({
    name: office?.name ?? '',
    email: office?.email ?? '',
    phone: office?.phone ?? '',
    address: office?.address ?? '',
  })

  const save = useMutation({
    mutationFn: () => api.put('/menro/office', { ...values, municipality_id: municipalityId }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['menro', 'office'] })
      toast.success('Office details saved.')
    },
  })
  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (event) => setValues({ ...values, [field]: event.target.value })

  return (
    <Card title="MENRO office" description="Shown to residents on report pages and notifications.">
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault()
          save.mutate()
        }}
      >
        <TextField label="Office name" required value={values.name} onChange={set('name')} error={fieldError('name')} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <TextField label="Email" type="email" value={values.email} onChange={set('email')} error={fieldError('email')} />
          <TextField label="Phone" type="tel" value={values.phone} onChange={set('phone')} error={fieldError('phone')} />
        </div>
        <TextField label="Address" value={values.address} onChange={set('address')} error={fieldError('address')} />
        <div className="flex justify-end">
          <Button type="submit" loading={save.isPending}>
            Save office details
          </Button>
        </div>
      </form>
    </Card>
  )
}

export function MunicipalityPage() {
  useDocumentTitle('Municipality & barangays')
  const { municipality } = useStaffMunicipality()

  const office = useQuery({
    queryKey: ['menro', 'office', municipality?.id],
    queryFn: () => api.get('/menro/office', { municipality_id: municipality.id }).then((response) => response.data),
    enabled: Boolean(municipality?.id),
  })
  const config = useQuery(mapConfigQuery(municipality?.id))

  if (office.isLoading) return <PageLoader />
  if (office.isError) return <ErrorState error={office.error} onRetry={office.refetch} />

  const data = office.data

  return (
    <div className="space-y-5">
      <PageHeader title="Municipality & barangays" subtitle={`${data.name}${data.province ? `, ${data.province.name}` : ''}${data.district ? ` · ${data.district.name}` : ''}`} />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <OfficeForm key={data.office?.id ?? 'new'} office={data.office} municipalityId={municipality.id} />
        <Card title="Geographic coverage">
          <MunicipalityMap config={config.data} className="h-64" label={coverageLabel(config.data)} />
          <MapLegend config={config.data} />
          {!data.has_boundary && (
            <Notice tone="info" className="mt-3">
              No municipal boundary is configured. Report locations are checked against a radius around the map center. A system administrator can import a verified boundary.
            </Notice>
          )}
          {data.has_boundary && !data.boundary_verified && (
            <Notice tone="attention" className="mt-3">
              The configured boundary is illustrative ({data.boundary_source ?? 'source not recorded'}). Do not treat it as an official boundary.
            </Notice>
          )}
        </Card>
      </div>

      <BarangayManager municipalityId={municipality.id} />
    </div>
  )
}
