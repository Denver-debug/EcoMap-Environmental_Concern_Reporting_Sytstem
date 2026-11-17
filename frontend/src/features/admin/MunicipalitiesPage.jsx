import { useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, SearchInput } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { usePagedList } from '../../hooks/usePagedList'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'

export function MunicipalitiesPage() {
  useDocumentTitle('Municipalities & offices')
  const { pagination } = useSettings()
  const [search, setSearch] = useState('')
  const municipalities = useQuery({
    queryKey: ['admin', 'municipalities'],
    queryFn: () => api.get('/admin/municipalities').then((response) => response.data),
  })

  const rows = (municipalities.data ?? []).filter((item) => item.name.toLowerCase().includes(search.toLowerCase()))
  const paged = usePagedList(rows, pagination.per_page)

  return (
    <div className="space-y-5">
      <PageHeader
        title="Municipalities & offices"
        subtitle="Onboard new MENRO offices, configure maps, and activate or deactivate municipalities without losing history."
        actions={
          <Button to="/admin/municipalities/new" icon={Plus}>
            Onboard municipality
          </Button>
        }
      />
      <Card bodyClassName="p-3 sm:p-4">
        <SearchInput
          label="Search municipalities"
          value={search}
          onChange={(value) => {
            setSearch(value)
            paged.setPage(1)
          }}
          className="mb-3 max-w-sm"
        />
        {municipalities.isLoading ? (
          <SkeletonList rows={5} />
        ) : municipalities.isError ? (
          <ErrorState error={municipalities.error} onRetry={municipalities.refetch} />
        ) : (
          <>
            <ResponsiveTable
              caption="Municipalities"
              rows={paged.items}
              rowLink={(row) => `/admin/municipalities/${row.id}`}
              rowLabel={(row) => `Configure ${row.name}`}
              columns={[
                {
                  key: 'name',
                  header: 'Municipality',
                  primary: true,
                  render: (row) => (
                    <span className="block">
                      <span className="flex flex-wrap items-center gap-1.5">
                        {row.name}
                        {row.is_demo && <Badge>Demo</Badge>}
                      </span>
                      <span className="block text-xs font-normal text-muted">
                        {row.province?.name}
                        {row.district ? ` · ${row.district.name}` : ''}
                      </span>
                    </span>
                  ),
                },
                { key: 'status', header: 'Status', render: (row) => (row.is_active ? <Badge tone="success">Active</Badge> : <Badge>{row.onboarded_at ? 'Inactive' : 'Not onboarded'}</Badge>) },
                { key: 'office', header: 'MENRO office', render: (row) => row.office?.name ?? '—' },
                { key: 'barangays', header: 'Barangays', render: (row) => formatNumber(row.barangays_count ?? 0) },
                { key: 'reports', header: 'Reports', render: (row) => formatNumber(row.concerns_count ?? 0) },
                {
                  key: 'map',
                  header: 'Map',
                  render: (row) => (row.has_boundary ? (row.boundary_verified ? 'Verified boundary' : 'Illustrative boundary') : row.center ? 'Center only' : 'Not configured'),
                },
              ]}
            />
            <Pagination meta={paged.meta} onPageChange={paged.setPage} />
          </>
        )}
      </Card>
    </div>
  )
}
