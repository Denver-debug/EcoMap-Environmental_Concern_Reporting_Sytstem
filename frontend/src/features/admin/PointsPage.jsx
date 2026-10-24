import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Card } from '../../components/ui/Card'
import { FilterSelect } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { municipalitiesQuery } from '../../lib/queries'
import { PointAdjustmentForm } from '../menro/PointAdjustmentForm'
import { PointRulesEditor } from '../menro/PointRulesEditor'

export function PointsPage() {
  useDocumentTitle('EcoPoints rules')
  const municipalities = useQuery(municipalitiesQuery())
  const [municipalityId, setMunicipalityId] = useState('')
  const selected = Number(municipalityId) || municipalities.data?.[0]?.id

  return (
    <div className="space-y-5">
      <PageHeader title="EcoPoints rules" subtitle="Platform defaults and municipality overrides. Rule changes apply to future events only." />

      <Card>
        <FilterSelect
          label="Municipality"
          value={selected ?? ''}
          onChange={(event) => setMunicipalityId(event.target.value)}
          options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
          className="mb-5 max-w-xs"
        />
        <PointRulesEditor municipalityId={selected} showPlatform />
      </Card>

      <Card title="Manual adjustment" description="Signed ledger entry with a mandatory reason; recorded in the audit log.">
        <PointAdjustmentForm key={selected} municipalityId={selected} />
      </Card>
    </div>
  )
}
