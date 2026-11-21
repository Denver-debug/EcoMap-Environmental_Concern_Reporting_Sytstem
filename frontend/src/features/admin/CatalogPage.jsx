import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { ErrorState, SkeletonList } from '../../components/ui/feedback'
import { Checkbox, ColorField, SelectField, TextField } from '../../components/ui/inputs'
import { Modal } from '../../components/ui/Modal'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { usePagedList } from '../../hooks/usePagedList'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'
import { ICON_OPTIONS } from '../../lib/icons'
import { categoryColor } from '../../lib/markers'

const CRITERIA = [
  { value: 'verified_reports', label: 'Verified reports submitted' },
  { value: 'resolved_reports', label: 'Reports that reached resolution' },
  { value: 'points_earned', label: 'EcoPoints earned' },
  { value: 'challenges_completed', label: 'Challenges completed' },
  { value: 'events_attended', label: 'Eco events attended' },
  { value: 'cleanups_approved', label: 'Clean-up posts approved by MENRO' },
  { value: 'contest_wins', label: 'Photo contest wins' },
  { value: 'manual', label: 'Challenge reward only' },
]

function CatalogModal({ kind, item, onClose }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const isBadge = kind === 'badges'
  const [values, setValues] = useState(
    isBadge
      ? { name: item?.name ?? '', description: item?.description ?? '', icon: item?.icon ?? 'award', criteria_type: item?.criteria_type ?? 'verified_reports', threshold: item?.threshold ?? 1, is_active: item?.is_active ?? true }
      : { name: item?.name ?? '', description: item?.description ?? '', icon: item?.icon ?? 'leaf', color: item?.color ?? null, sort_order: item?.sort_order ?? 10, is_active: item?.is_active ?? true },
  )

  const save = useMutation({
    mutationFn: () => {
      const body = { ...values, ...(isBadge ? { threshold: Number(values.threshold) } : { sort_order: Number(values.sort_order) }) }
      return item ? api.put(`/admin/${kind}/${item.id}`, body) : api.post(`/admin/${kind}`, body)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', kind] })
      queryClient.invalidateQueries({ queryKey: [isBadge ? 'gamification' : 'categories'] })
      toast.success(`${isBadge ? 'Badge' : 'Category'} saved.`)
      onClose()
    },
  })
  const errors = (name) => save.error?.field?.(name)

  return (
    <Modal
      open
      onClose={onClose}
      title={`${item ? 'Edit' : 'New'} ${isBadge ? 'badge' : 'category'}`}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button loading={save.isPending} onClick={() => save.mutate()}>
            Save
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <TextField label="Name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={errors('name')} />
        <TextField label="Description" required={isBadge} value={values.description} onChange={(event) => setValues({ ...values, description: event.target.value })} error={errors('description')} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <SelectField label="Icon" value={values.icon} onChange={(event) => setValues({ ...values, icon: event.target.value })} options={ICON_OPTIONS.map((name) => ({ value: name, label: name }))} error={errors('icon')} />
          {isBadge ? (
            <TextField label="Threshold" type="number" min={1} value={values.threshold} onChange={(event) => setValues({ ...values, threshold: event.target.value })} error={errors('threshold')} />
          ) : (
            <TextField label="Display order" type="number" min={0} value={values.sort_order} onChange={(event) => setValues({ ...values, sort_order: event.target.value })} error={errors('sort_order')} />
          )}
        </div>
        {!isBadge && (
          <ColorField
            label="Map colour"
            value={values.color}
            onChange={(color) => setValues({ ...values, color })}
            defaultColor={categoryColor({ slug: item?.slug ?? values.name })}
            hint="Used for this category's map markers and legend when maps are coloured by category. Must keep white symbols readable."
            error={errors('color')}
          >
            <span aria-hidden="true" className="inline-flex size-9 shrink-0 items-center justify-center rounded-full text-white ring-2 ring-surface shadow" style={{ background: values.color ?? categoryColor({ slug: item?.slug ?? values.name }) }}>
              <DynamicIcon name={values.icon} className="size-4" />
            </span>
          </ColorField>
        )}
        {isBadge && <SelectField label="Earned for" value={values.criteria_type} onChange={(event) => setValues({ ...values, criteria_type: event.target.value })} options={CRITERIA} error={errors('criteria_type')} />}
        <Checkbox
          label="Active"
          description={isBadge ? 'Inactive badges are not awarded. Badges already earned are kept.' : 'Inactive categories are hidden from new reports but keep their history.'}
          checked={values.is_active}
          onChange={(event) => setValues({ ...values, is_active: event.target.checked })}
        />
      </div>
    </Modal>
  )
}

export function CatalogPage() {
  useDocumentTitle('Categories & badges')
  const { pagination } = useSettings()
  const [tab, setTab] = useState('categories')
  const [modal, setModal] = useState(null)

  const list = useQuery({
    queryKey: ['admin', tab],
    queryFn: () => api.get(`/admin/${tab}`).then((response) => response.data),
  })
  const paged = usePagedList(list.data, pagination.per_page)

  const columns =
    tab === 'categories'
      ? [
          { key: 'name', header: 'Category', primary: true, render: (row) => <span className="inline-flex items-center gap-2"><DynamicIcon name={row.icon} className="size-4 text-brand-700" />{row.name}</span> },
          { key: 'description', header: 'Description', render: (row) => row.description ?? '—' },
          { key: 'order', header: 'Order', render: (row) => row.sort_order },
          { key: 'reports', header: 'Reports', render: (row) => formatNumber(row.concerns_count ?? 0) },
          { key: 'status', header: 'Status', render: (row) => (row.is_active ? <Badge tone="success">Active</Badge> : <Badge>Inactive</Badge>) },
          { key: 'edit', header: 'Actions', render: (row) => <Button variant="ghost" size="sm" icon={Pencil} onClick={() => setModal({ item: row })}>Edit</Button> },
        ]
      : [
          { key: 'name', header: 'Badge', primary: true, render: (row) => <span className="inline-flex items-center gap-2"><DynamicIcon name={row.icon} className="size-4 text-brand-700" />{row.name}</span> },
          { key: 'criteria', header: 'Earned for', render: (row) => (row.criteria_type === 'manual' ? row.criteria_label : `${row.threshold} · ${row.criteria_label.toLowerCase()}`) },
          { key: 'earned', header: 'Earned by', render: (row) => formatNumber(row.earned_count ?? 0) },
          { key: 'status', header: 'Status', render: (row) => (row.is_active ? <Badge tone="success">Active</Badge> : <Badge>Inactive</Badge>) },
          { key: 'edit', header: 'Actions', render: (row) => <Button variant="ghost" size="sm" icon={Pencil} onClick={() => setModal({ item: row })}>Edit</Button> },
        ]

  return (
    <div className="space-y-5">
      <PageHeader
        title="Categories & badges"
        subtitle="Platform-wide catalogs. Deactivate instead of deleting so history stays intact."
        actions={
          <Button icon={Plus} onClick={() => setModal({ item: null })}>
            New {tab === 'categories' ? 'category' : 'badge'}
          </Button>
        }
      />
      <Tabs
        tabs={[
          { value: 'categories', label: 'Concern categories' },
          { value: 'badges', label: 'Badges' },
        ]}
        value={tab}
        onChange={(next) => {
          setTab(next)
          paged.setPage(1)
        }}
      />
      <Card bodyClassName="p-3 sm:p-4">
        {list.isLoading ? (
          <SkeletonList rows={5} />
        ) : list.isError ? (
          <ErrorState error={list.error} onRetry={list.refetch} />
        ) : (
          <>
            <ResponsiveTable caption={tab} rows={paged.items} columns={columns} />
            <Pagination meta={paged.meta} onPageChange={paged.setPage} />
          </>
        )}
      </Card>
      {modal && <CatalogModal kind={tab} item={modal.item} onClose={() => setModal(null)} />}
    </div>
  )
}
