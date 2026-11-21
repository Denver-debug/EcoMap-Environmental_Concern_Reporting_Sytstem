import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, Pencil, RefreshCw, Send, ShieldOff, ShieldPlus, Trash2, UserPlus } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, FormError, Notice, SkeletonList } from '../../components/ui/feedback'
import { FilterSelect, SelectField, TextField } from '../../components/ui/inputs'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { FilterBar, PageHeader, Pagination, SearchInput } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useAuth } from '../../hooks/useAuth'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatRelative } from '../../lib/format'
import { barangaysQuery, municipalitiesQuery } from '../../lib/queries'
import { ROLE_LABELS, roleScope } from '../../lib/status'

const ALL_ROLES = Object.entries(ROLE_LABELS).map(([value, label]) => ({ value, label }))

function useGeography() {
  return useQuery({ queryKey: ['admin', 'geography'], queryFn: () => api.get('/admin/geography').then((response) => response.data) })
}

function RoleScopeFields({ role, values, setValues, geography, errors, municipalityId }) {
  const barangays = useQuery({ ...barangaysQuery(municipalityId), enabled: role === 'barangay_official' && Boolean(municipalityId) })
  const districts = (geography?.provinces ?? []).flatMap((province) => province.districts.map((district) => ({ value: district.id, label: `${district.name}, ${province.name}` })))

  if (role === 'menro_admin' || role === 'menro_staff') {
    return (
      <SelectField
        label="MENRO office"
        required
        placeholder="Select office"
        value={values.menro_office_id}
        onChange={(event) => setValues({ ...values, menro_office_id: event.target.value })}
        options={(geography?.offices ?? []).map((office) => ({ value: office.id, label: office.name }))}
        error={errors('menro_office_id')}
      />
    )
  }

  if (role === 'barangay_official' && municipalityId !== undefined) {
    return (
      <SelectField
        label="Barangay represented"
        required
        placeholder={!municipalityId ? 'This person has no municipality' : 'Select barangay'}
        disabled={!municipalityId}
        value={values.barangay_id ?? ''}
        onChange={(event) => setValues({ ...values, barangay_id: event.target.value })}
        options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
        error={errors('barangay_id')}
        hint="A barangay official represents a barangay of their own municipality."
      />
    )
  }

  if (role === 'district_admin') {
    return (
      <SelectField
        label="District"
        required
        placeholder="Select district"
        value={values.district_id}
        onChange={(event) => setValues({ ...values, district_id: event.target.value })}
        options={districts}
        error={errors('district_id')}
      />
    )
  }

  return null
}

/** Home municipality of a community account; only municipalities EcoMap serves are offered. */
function ResidenceFields({ values, setValues, errors, barangayRequired = false }) {
  const municipalities = useQuery(municipalitiesQuery())
  const barangays = useQuery(barangaysQuery(values.municipality_id))

  if (municipalities.isError) {
    return (
      <div role="alert">
        <Notice tone="danger" title="Municipalities could not be loaded">
          <p>{municipalities.error.message}</p>
          <Button variant="secondary" size="sm" icon={RefreshCw} className="mt-2" loading={municipalities.isFetching} onClick={() => municipalities.refetch()}>
            Try again
          </Button>
        </Notice>
      </div>
    )
  }

  const empty = municipalities.isSuccess && !municipalities.data.length

  return (
    <>
      <SelectField
        label="Municipality"
        required
        placeholder={municipalities.isLoading ? 'Loading municipalities…' : empty ? 'No municipality is onboarded yet' : 'Select municipality'}
        disabled={!municipalities.data?.length}
        value={values.municipality_id}
        onChange={(event) => setValues({ ...values, municipality_id: event.target.value, barangay_id: '' })}
        options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
        error={errors('municipality_id')}
        hint={empty ? 'Onboard and activate a municipality before adding residents.' : undefined}
      />
      <SelectField
        label="Barangay"
        placeholder={!values.municipality_id ? 'Choose a municipality first' : barangays.isLoading ? 'Loading…' : barangays.isError ? 'Barangays unavailable' : 'Select barangay'}
        disabled={!values.municipality_id}
        value={values.barangay_id}
        onChange={(event) => setValues({ ...values, barangay_id: event.target.value })}
        options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
        error={errors('barangay_id')}
        required={barangayRequired}
        hint={barangayRequired ? 'The barangay this account represents.' : 'Optional.'}
      />
    </>
  )
}

function CreateUserModal({ onClose, roleOptions, geography, defaultOffice }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({
    name: '',
    email: '',
    phone: '',
    role: roleOptions[0]?.value ?? 'menro_staff',
    menro_office_id: defaultOffice ?? '',
    district_id: '',
    municipality_id: '',
    barangay_id: '',
  })
  // Barangay accounts live in, and represent, a barangay.
  const resident = values.role === 'community' || values.role === 'barangay_official'

  const create = useMutation({
    mutationFn: () =>
      api.post('/admin/users', {
        ...values,
        phone: values.phone || null,
        menro_office_id: values.menro_office_id ? Number(values.menro_office_id) : null,
        district_id: values.district_id ? Number(values.district_id) : null,
        // Personnel take their municipality from their office or district.
        municipality_id: resident && values.municipality_id ? Number(values.municipality_id) : null,
        barangay_id: resident && values.barangay_id ? Number(values.barangay_id) : null,
      }),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.success(`Account created. We emailed ${response.data.email} an invitation to choose a password.`)
      onClose()
    },
  })
  const errors = (name) => create.error?.field?.(name)

  return (
    <Modal
      open
      onClose={onClose}
      title="Create account"
      description="We email the person an invitation to choose their own password. Nobody else ever knows it."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button loading={create.isPending} onClick={() => create.mutate()}>
            Create account
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <FormError error={create.error?.status === 403 ? create.error : null} />
        <TextField label="Full name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={errors('name')} />
        <TextField label="Email" type="email" required value={values.email} onChange={(event) => setValues({ ...values, email: event.target.value })} error={errors('email')} />
        <TextField label="Mobile number" type="tel" value={values.phone} onChange={(event) => setValues({ ...values, phone: event.target.value })} error={errors('phone')} />

        <SelectField label="Role" required value={values.role} onChange={(event) => setValues({ ...values, role: event.target.value })} options={roleOptions} error={errors('role')} />
        <RoleScopeFields role={values.role} values={values} setValues={setValues} geography={geography} errors={errors} />
        {resident && <ResidenceFields values={values} setValues={setValues} errors={errors} barangayRequired={values.role === 'barangay_official'} />}
      </div>
    </Modal>
  )
}

function EditUserModal({ user, onClose, currentUserId }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({ name: user.name, email: user.email, phone: user.phone ?? '', status: user.status })

  const save = useMutation({
    mutationFn: () =>
      api.put(`/admin/users/${user.id}`, {
        ...values,
        phone: values.phone || null,
        municipality_id: user.municipality?.id ?? null,
        barangay_id: user.barangay?.id ?? null,
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.success('Account updated.')
      onClose()
    },
  })
  const errors = (name) => save.error?.field?.(name)

  return (
    <Modal
      open
      onClose={onClose}
      title={`Edit ${user.name}`}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button loading={save.isPending} onClick={() => save.mutate()}>
            Save account
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <FormError error={save.error?.status === 403 ? save.error : null} />
        <TextField label="Full name" required value={values.name} onChange={(event) => setValues({ ...values, name: event.target.value })} error={errors('name')} />
        <TextField
          label="Email"
          type="email"
          required
          value={values.email}
          onChange={(event) => setValues({ ...values, email: event.target.value })}
          error={errors('email')}
          hint={values.email !== user.email ? 'The new address must confirm through a link, and the old one is told.' : undefined}
        />
        <TextField label="Mobile number" type="tel" value={values.phone} onChange={(event) => setValues({ ...values, phone: event.target.value })} error={errors('phone')} />
        <SelectField
          label="Status"
          value={values.status}
          disabled={user.id === currentUserId}
          onChange={(event) => setValues({ ...values, status: event.target.value })}
          options={[
            { value: 'active', label: 'Active' },
            { value: 'suspended', label: 'Suspended (signed out, cannot sign in)' },
          ]}
          error={errors('status')}
          hint={user.id === currentUserId ? 'You cannot suspend your own account.' : undefined}
        />
        <AccountAccess user={user} currentUserId={currentUserId} />
      </div>
    </Modal>
  )
}

/**
 * Help with signing in, without an administrator ever seeing or setting a
 * password: resend the invitation, email a reset code, or reset two-factor
 * for someone who lost their phone.
 */
function AccountAccess({ user, currentUserId }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [confirmReset, setConfirmReset] = useState(false)

  const action = useMutation({
    mutationFn: (path) => api.post(`/admin/users/${user.id}/${path}`),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      setConfirmReset(false)
      toast.success(response.message)
    },
  })

  return (
    <section aria-label="Sign-in help" className="space-y-3 rounded-xl bg-canvas-raised p-3 ring-1 ring-line">
      <p className="flex flex-wrap items-center gap-2 text-sm font-semibold">
        Sign-in
        {user.invitation_pending && <Badge tone="attention">Invitation pending</Badge>}
        {user.two_factor_enabled && <Badge tone="success">Two-factor on</Badge>}
      </p>
      <div className="flex flex-wrap gap-2">
        {user.invitation_pending ? (
          <Button variant="secondary" size="sm" icon={Send} loading={action.isPending && action.variables === 'invitation'} onClick={() => action.mutate('invitation')}>
            Resend invitation
          </Button>
        ) : (
          <Button variant="secondary" size="sm" icon={KeyRound} loading={action.isPending && action.variables === 'password-reset'} onClick={() => action.mutate('password-reset')} disabled={user.status !== 'active'}>
            Send password reset email
          </Button>
        )}
        {user.two_factor_enabled && user.id !== currentUserId && (
          <Button variant="danger-outline" size="sm" icon={ShieldOff} onClick={() => setConfirmReset(true)}>
            Reset two-factor
          </Button>
        )}
      </div>
      {action.error && <FormError error={action.error} />}
      <ConfirmDialog
        open={confirmReset}
        onClose={() => setConfirmReset(false)}
        onConfirm={() => action.mutate('two-factor/reset')}
        loading={action.isPending && action.variables === 'two-factor/reset'}
        tone="danger"
        title={`Reset two-factor for ${user.name}?`}
        message="Only do this after confirming who is asking, for example in person or by phone. They are signed out everywhere and set up two-factor again at their next sign-in."
        confirmLabel="Reset two-factor"
      />
    </section>
  )
}

function RolesModal({ user, onClose, roleOptions, geography, defaultOffice }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [values, setValues] = useState({ role: roleOptions[0]?.value ?? 'menro_staff', menro_office_id: defaultOffice ?? '', district_id: '', barangay_id: '' })
  const [revoking, setRevoking] = useState(null)
  const [roles, setRoles] = useState(user.roles)

  const grant = useMutation({
    mutationFn: () =>
      api.post(`/admin/users/${user.id}/roles`, {
        role: values.role,
        menro_office_id: values.menro_office_id ? Number(values.menro_office_id) : null,
        district_id: values.district_id ? Number(values.district_id) : null,
        barangay_id: values.role === 'barangay_official' && values.barangay_id ? Number(values.barangay_id) : null,
      }),
    onSuccess: (response) => {
      setRoles(response.data.roles)
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.success('Role granted.')
    },
    onError: (error) => error.status === 403 && toast.error(error.message),
  })
  const revoke = useMutation({
    mutationFn: (assignment) => api.delete(`/admin/users/${user.id}/roles/${assignment.id}`),
    onSuccess: (_, assignment) => {
      setRoles((current) => current.filter((role) => role.id !== assignment.id))
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.success('Role removed.')
      setRevoking(null)
    },
    onError: (error) => {
      toast.error(error.field?.('role') ?? error.message)
      setRevoking(null)
    },
  })
  const errors = (name) => grant.error?.field?.(name)

  return (
    <Modal open onClose={onClose} title={`Roles · ${user.name}`} description="Roles define what this person can do and where. The server rejects grants beyond your authority." size="lg">
      <ul className="space-y-2">
        {roles.map((role) => (
          <li key={role.id} className="flex items-center justify-between gap-3 rounded-lg bg-canvas-raised px-3 py-2 text-sm">
            <span className="min-w-0">
              <span className="block font-semibold">{role.label}</span>
              <span className="block text-xs text-muted">{roleScope(role)}</span>
            </span>
            <button type="button" onClick={() => setRevoking(role)} className="inline-flex size-9 items-center justify-center rounded-md text-danger-700 hover:bg-danger-50" aria-label={`Remove ${role.label}`}>
              <Trash2 aria-hidden="true" className="size-4" />
            </button>
          </li>
        ))}
        {!roles.length && <p className="text-sm text-muted">No roles assigned.</p>}
      </ul>

      <div className="mt-5 space-y-3 border-t border-line pt-4">
        <h3 className="text-sm font-semibold">Grant a role</h3>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <SelectField label="Role" value={values.role} onChange={(event) => setValues({ ...values, role: event.target.value })} options={roleOptions} error={errors('role')} />
          <RoleScopeFields role={values.role} values={values} setValues={setValues} geography={geography} errors={errors} municipalityId={user.municipality?.id ?? null} />
        </div>
        <Button icon={ShieldPlus} loading={grant.isPending} onClick={() => grant.mutate()}>
          Grant role
        </Button>
      </div>

      <ConfirmDialog
        open={Boolean(revoking)}
        onClose={() => setRevoking(null)}
        title="Remove this role?"
        message={revoking ? `${user.name} will lose ${revoking.label} access${revoking.office ? ` for ${revoking.office.name}` : ''}.` : ''}
        confirmLabel="Remove role"
        tone="danger"
        loading={revoke.isPending}
        onConfirm={() => revoke.mutate(revoking)}
      />
    </Modal>
  )
}

export function UsersPage() {
  useDocumentTitle('Users & roles')
  const { user: currentUser } = useAuth()
  const isSystemAdmin = Boolean(currentUser?.abilities?.manage_platform)
  const [filters, setFilters] = useState({ search: '', role: '', status: '', page: 1 })
  const [modal, setModal] = useState(null)
  const term = useDebouncedValue(filters.search)
  const geography = useGeography()
  const { pagination } = useSettings()

  const myOffices = (currentUser?.roles ?? []).filter((role) => role.slug === 'menro_admin' && role.office).map((role) => role.office.id)
  const roleOptions = isSystemAdmin ? ALL_ROLES : ALL_ROLES.filter((role) => role.value === 'menro_staff')
  const scopedGeography = isSystemAdmin ? geography.data : geography.data && { ...geography.data, offices: geography.data.offices.filter((office) => myOffices.includes(office.id)) }

  const query = { search: term || undefined, role: filters.role || undefined, status: filters.status || undefined, page: filters.page, per_page: pagination.per_page }
  const users = useQuery({
    queryKey: ['admin', 'users', query],
    queryFn: () => api.get('/admin/users', query),
    placeholderData: keepPreviousData,
  })

  return (
    <div className="space-y-5">
      <PageHeader
        title="Users & roles"
        subtitle={isSystemAdmin ? 'All accounts and role assignments' : 'Staff of your MENRO office'}
        actions={
          <Button icon={UserPlus} onClick={() => setModal({ type: 'create' })}>
            {isSystemAdmin ? 'Create account' : 'Add staff member'}
          </Button>
        }
      />

      <FilterBar>
        <SearchInput label="Search" value={filters.search} onChange={(value) => setFilters({ ...filters, search: value, page: 1 })} placeholder="Name or email" className="min-[480px]:col-span-2" />
        <FilterSelect label="Role" value={filters.role} onChange={(event) => setFilters({ ...filters, role: event.target.value, page: 1 })} options={[{ value: '', label: 'Any role' }, ...ALL_ROLES]} />
        <FilterSelect
          label="Status"
          value={filters.status}
          onChange={(event) => setFilters({ ...filters, status: event.target.value, page: 1 })}
          options={[
            { value: '', label: 'Any status' },
            { value: 'active', label: 'Active' },
            { value: 'suspended', label: 'Suspended' },
          ]}
        />
      </FilterBar>

      <Card bodyClassName="p-3 sm:p-4">
        {users.isLoading ? (
          <SkeletonList rows={6} />
        ) : users.isError ? (
          <ErrorState error={users.error} onRetry={users.refetch} />
        ) : users.data?.data?.length ? (
          <div className={users.isFetching ? 'opacity-70' : undefined}>
            <ResponsiveTable
              caption="Accounts"
              rows={users.data.data}
              columns={[
                {
                  key: 'name',
                  header: 'Account',
                  primary: true,
                  render: (row) => (
                    <span className="block min-w-0">
                      <span className="flex flex-wrap items-center gap-1.5">
                        {row.name}
                        {row.is_demo && <Badge>Demo</Badge>}
                      </span>
                      <span className="block text-xs font-normal break-all text-muted">{row.email}</span>
                    </span>
                  ),
                },
                {
                  key: 'roles',
                  header: 'Roles',
                  render: (row) => (
                    <span className="flex flex-wrap gap-1">
                      {row.roles.map((role) => (
                        <Badge key={role.id} tone={role.slug === 'community' ? 'neutral' : 'brand'}>
                          {role.label}
                          {role.office ? ` · ${role.office.name.replace('MENRO ', '')}` : role.barangay ? ` · ${role.barangay.name}` : ''}
                        </Badge>
                      ))}
                    </span>
                  ),
                },
                { key: 'municipality', header: 'Municipality', render: (row) => row.municipality?.name ?? '—' },
                {
                  key: 'status',
                  header: 'Status',
                  render: (row) =>
                    row.invitation_pending && row.status === 'active' ? (
                      <Badge tone="attention">Invited</Badge>
                    ) : (
                      <Badge tone={row.status === 'active' ? 'success' : 'danger'}>{row.status === 'active' ? 'Active' : 'Suspended'}</Badge>
                    ),
                },
                { key: 'login', header: 'Last sign-in', render: (row) => (row.last_login_at ? formatRelative(row.last_login_at) : 'Never') },
                {
                  key: 'actions',
                  header: 'Actions',
                  render: (row) => (
                    <span className="flex gap-1">
                      <Button variant="ghost" size="sm" icon={Pencil} onClick={() => setModal({ type: 'edit', user: row })}>
                        Edit
                      </Button>
                      <Button variant="ghost" size="sm" icon={ShieldPlus} onClick={() => setModal({ type: 'roles', user: row })}>
                        Roles
                      </Button>
                    </span>
                  ),
                },
              ]}
            />
            <Pagination meta={users.data.meta} onPageChange={(page) => setFilters({ ...filters, page })} />
          </div>
        ) : (
          <EmptyState title="No accounts match" description="Try another search or filter." />
        )}
      </Card>

      {modal?.type === 'create' && <CreateUserModal onClose={() => setModal(null)} roleOptions={roleOptions} geography={scopedGeography} defaultOffice={myOffices[0]} />}
      {modal?.type === 'edit' && <EditUserModal user={modal.user} currentUserId={currentUser?.id} onClose={() => setModal(null)} />}
      {modal?.type === 'roles' && <RolesModal user={modal.user} onClose={() => setModal(null)} roleOptions={roleOptions} geography={scopedGeography} defaultOffice={myOffices[0]} />}
    </div>
  )
}
