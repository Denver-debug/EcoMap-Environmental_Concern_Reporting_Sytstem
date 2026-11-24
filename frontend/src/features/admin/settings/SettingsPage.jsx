import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CircleAlert, CircleCheck, RotateCcw, Save } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { LocationPicker } from '../../../components/map/LocationPicker'
import { Button } from '../../../components/ui/Button'
import { Card } from '../../../components/ui/Card'
import { ErrorState, FormError, Notice, PageLoader } from '../../../components/ui/feedback'
import { Checkbox, ColorField, SelectField, TextareaField, TextField } from '../../../components/ui/inputs'
import { ConfirmDialog } from '../../../components/ui/Modal'
import { PageHeader, Tabs } from '../../../components/ui/navigation'
import { useDocumentTitle } from '../../../hooks/useDocumentTitle'
import { useToast } from '../../../hooks/useToast'
import { api } from '../../../lib/api'
import { formatDateTime } from '../../../lib/format'
import { contrastRatio, readableTextOn, themeContrastIssues } from '../../../lib/theme'
import { BrandingAssets } from './BrandingAssets'
import { ThemePreview } from './ThemePreview'

const TABS = [
  { value: 'branding', label: 'Branding', groups: ['branding'] },
  { value: 'theme', label: 'Theme', groups: ['theme'] },
  { value: 'maps', label: 'Maps & navigation', groups: ['map', 'navigation'] },
  { value: 'reports', label: 'Reports & lists', groups: ['reports', 'pagination'] },
  { value: 'features', label: 'Features & notices', groups: ['features', 'notifications', 'announcement'] },
  { value: 'security', label: 'Security', groups: ['security'] },
  { value: 'appearance', label: 'Appearance', groups: ['appearance'] },
]

const THEME_FIELDS = [
  ['primary', 'Primary', 'Buttons, highlights, and the main brand colour.'],
  ['secondary', 'Secondary', 'Staff navigation and dark panels (white text on top).'],
  ['accent', 'Accent', 'Rewards, badges, and sunny highlights.'],
  ['background', 'Page background', 'Behind cards in light mode.'],
  ['surface', 'Cards and panels', 'Card, menu, and form backgrounds in light mode.'],
  ['text', 'Main text', 'Headings and body text in light mode.'],
  ['muted', 'Muted text', 'Hints, dates, and secondary details in light mode.'],
  ['border', 'Borders', 'Card and field outlines in light mode.'],
  ['success', 'Success', 'Resolved reports and confirmations.'],
  ['warning', 'Warning', 'Pending work and cautions.'],
  ['danger', 'Error', 'Errors and destructive actions.'],
  ['link', 'Links', 'Text links. Defaults to a shade of the primary colour.'],
]

const LAYER_LABELS = { street: 'Street map', satellite: 'Satellite imagery', topo: 'Terrain' }

function pickGroups(source, groups) {
  return Object.fromEntries(groups.map((group) => [group, { ...(source?.[group] ?? {}) }]))
}

function lastChange(changes, groups) {
  let latest = null
  for (const [key, change] of Object.entries(changes ?? {})) {
    if (!groups.includes(key.split('.')[0]) || key.startsWith('branding.assets.')) continue
    if (!latest || change.updated_at > latest.updated_at) latest = change
  }
  return latest
}

function ContrastBadge({ ratio }) {
  const pass = ratio >= 4.5
  return (
    <span className={pass ? 'inline-flex items-center gap-1 text-xs font-semibold text-success-700' : 'inline-flex items-center gap-1 text-xs font-semibold text-danger-700'}>
      {pass ? <CircleCheck aria-hidden="true" className="size-3.5" /> : <CircleAlert aria-hidden="true" className="size-3.5" />}
      {ratio.toFixed(1)}:1 {pass ? 'readable' : 'too low'}
    </span>
  )
}

function SettingsForm({ tab, data }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const groups = tab.groups
  const saved = pickGroups(data.values, groups)
  const [draft, setDraft] = useState(saved)
  const [base, setBase] = useState(data.values)
  const [confirmReset, setConfirmReset] = useState(false)

  // A save or reset elsewhere replaces the form with the new values.
  if (base !== data.values) {
    setBase(data.values)
    setDraft(saved)
  }

  const apply = (response) => {
    queryClient.setQueryData(['admin', 'settings'], response.data)
    queryClient.invalidateQueries({ queryKey: ['settings'] })
  }

  const save = useMutation({
    mutationFn: () => api.put('/admin/settings', draft),
    onSuccess: (response) => {
      apply(response)
      toast.success(response.meta.changed.length ? 'Settings saved.' : 'No changes to save.')
    },
  })

  const reset = useMutation({
    mutationFn: async () => {
      let response
      for (const group of groups) response = await api.post('/admin/settings/reset', { group })
      return response
    },
    onSuccess: (response) => {
      apply(response)
      setConfirmReset(false)
      toast.success(`${tab.label} restored to the defaults.`)
    },
  })

  const set = (group, key) => (value) => setDraft((current) => ({ ...current, [group]: { ...current[group], [key]: value } }))
  const text = (group, key) => (event) => set(group, key)(event.target.value)
  const checked = (group, key) => (event) => set(group, key)(event.target.checked)
  const number = (group, key) => (event) => set(group, key)(event.target.value === '' ? '' : Number(event.target.value))
  const error = (group, key) => save.error?.field?.(`${group}.${key}`)
  const dirty = JSON.stringify(draft) !== JSON.stringify(saved)
  const issues = tab.value === 'theme' ? themeContrastIssues(draft.theme) : {}
  const blocked = Object.keys(issues).length > 0
  const changed = lastChange(data.changes, groups)
  const services = data.services

  const fields = {
    branding: () => {
      const b = draft.branding
      return (
        <div className="space-y-6">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <TextField label="System name" required maxLength={60} value={b.name ?? ''} onChange={text('branding', 'name')} error={error('branding', 'name')} hint="Shown in headers, page titles, and messages." />
            <TextField label="Short name" required maxLength={20} value={b.short_name ?? ''} onChange={text('branding', 'short_name')} error={error('branding', 'short_name')} hint="Used where space is tight, such as browser tabs." />
            <TextField label="Tagline" maxLength={120} value={b.tagline ?? ''} onChange={text('branding', 'tagline')} error={error('branding', 'tagline')} />
            <TextField label="Browser tab title" maxLength={80} value={b.browser_title ?? ''} onChange={text('branding', 'browser_title')} error={error('branding', 'browser_title')} hint="Home page title. Leave empty to use the name and tagline." />
            <TextField label="Organization" maxLength={120} value={b.organization ?? ''} onChange={text('branding', 'organization')} error={error('branding', 'organization')} hint="For example, the provincial or municipal government." />
            <TextField label="Contact email" type="email" maxLength={120} value={b.contact_email ?? ''} onChange={text('branding', 'contact_email')} error={error('branding', 'contact_email')} />
            <TextField label="Contact phone" maxLength={40} value={b.contact_phone ?? ''} onChange={text('branding', 'contact_phone')} error={error('branding', 'contact_phone')} />
            <TextField label="Short description" maxLength={200} value={b.description ?? ''} onChange={text('branding', 'description')} error={error('branding', 'description')} hint="Used by search engines and link previews." />
          </div>
          <TextareaField label="Footer text" rows={2} maxLength={240} value={b.footer_text ?? ''} onChange={text('branding', 'footer_text')} error={error('branding', 'footer_text')} />
          <TextareaField
            label="Home page welcome message"
            rows={3}
            maxLength={500}
            value={b.welcome_message ?? ''}
            onChange={text('branding', 'welcome_message')}
            error={error('branding', 'welcome_message')}
            hint="Replaces the introduction under the home page headline. Leave empty for the default."
          />
        </div>
      )
    },
    theme: () => (
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <div className="space-y-4">
          <Notice tone="info">
            Empty fields use the built-in palette. Background, card, text, muted, and border colours shape light mode; dark mode keeps its own readable neutrals and adapts your brand
            colours.
          </Notice>
          {THEME_FIELDS.map(([key, label, hint]) => {
            const value = draft.theme[key]
            const effective = value ?? data.theme_defaults[key]
            const badge =
              key === 'primary' ? (
                <ContrastBadge ratio={contrastRatio(effective, readableTextOn(effective))} />
              ) : key === 'secondary' ? (
                <ContrastBadge ratio={contrastRatio(effective, '#ffffff')} />
              ) : ['text', 'muted', 'link', 'danger'].includes(key) ? (
                <ContrastBadge ratio={contrastRatio(effective, draft.theme.surface ?? data.theme_defaults.surface)} />
              ) : null
            return (
              <div key={key} className="space-y-1">
                <ColorField label={label} value={value ?? null} defaultColor={data.theme_defaults[key]} onChange={set('theme', key)} hint={issues[key] ? undefined : hint} error={issues[key] ?? error('theme', key)} />
                {badge}
              </div>
            )
          })}
        </div>
        <div className="lg:sticky lg:top-24 lg:self-start">
          <ThemePreview theme={draft.theme} />
        </div>
      </div>
    ),
    maps: () => {
      const m = draft.map
      const n = draft.navigation
      return (
        <div className="space-y-6">
          <fieldset className="space-y-4">
            <legend className="text-base font-bold">Default map view</legend>
            <p className="text-sm text-muted">Used where no municipality view applies, such as new municipalities without a configured center.</p>
            <LocationPicker
              purpose="center"
              label="Default center"
              config={{ name: 'Default view', center: { lat: m.default_center_lat, lng: m.default_center_lng }, default_zoom: Number(m.default_zoom) }}
              value={{ lat: m.default_center_lat, lng: m.default_center_lng }}
              onChange={(position) => setDraft((current) => ({ ...current, map: { ...current.map, default_center_lat: position.lat, default_center_lng: position.lng } }))}
              error={error('map', 'default_center_lat') ?? error('map', 'default_center_lng')}
            />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <TextField label="Default zoom" type="number" min={3} max={18} value={m.default_zoom} onChange={number('map', 'default_zoom')} error={error('map', 'default_zoom')} hint="3 shows the region, 13 a town, 18 a street." />
              <SelectField
                label="Default map style"
                value={m.default_layer}
                onChange={text('map', 'default_layer')}
                options={['street', 'satellite', 'topo'].map((value) => ({ value, label: `${LAYER_LABELS[value]}${services.layers.includes(value) || value === 'street' ? '' : ' (not configured)'}` }))}
                error={error('map', 'default_layer')}
              />
            </div>
            <div className="space-y-3">
              <Checkbox label="Offer satellite imagery" checked={Boolean(m.satellite_enabled)} onChange={checked('map', 'satellite_enabled')} description="Imagery provider and its terms are set in the server environment." />
              <Checkbox label="Offer the terrain map" checked={Boolean(m.topo_enabled)} onChange={checked('map', 'topo_enabled')} />
              <Checkbox
                label="Offer the 3D view"
                checked={Boolean(m.enable_3d)}
                onChange={checked('map', 'enable_3d')}
                disabled={!services.three_d_configured}
                description={services.three_d_configured ? 'Tilt and rotate maps on report pages and navigation. Loads only when someone opens it.' : 'Not available: no 3D map style is configured on the server.'}
              />
            </div>
          </fieldset>
          <fieldset className="space-y-3 border-t border-line pt-6">
            <legend className="text-base font-bold">Navigation for MENRO staff</legend>
            <p className="text-sm text-muted">
              Routing service: <strong className="font-semibold text-ink">{services.routing_driver}</strong>
              {services.routing_available ? ' (available).' : ' (unavailable; staff can still open directions in other map apps).'}
            </p>
            <Checkbox label="In-app road directions" checked={Boolean(n.routing_enabled)} onChange={checked('navigation', 'routing_enabled')} description="Plans routes from an officer's position to a report through the routing service." />
            <Checkbox label="Live navigation" checked={Boolean(n.live_enabled)} onChange={checked('navigation', 'live_enabled')} description="Lets officers follow their position and get new routes. Always opt-in; never recorded or shared." />
            <SelectField
              label="Default travel mode"
              value={n.default_profile}
              onChange={text('navigation', 'default_profile')}
              options={[
                { value: 'driving', label: 'Vehicle' },
                { value: 'walking', label: 'Walking' },
              ]}
              className="max-w-xs"
            />
          </fieldset>
        </div>
      )
    },
    reports: () => {
      const r = draft.reports
      return (
        <div className="space-y-6">
          <fieldset className="space-y-4">
            <legend className="text-base font-bold">Report submission</legend>
            <Checkbox label="Require at least one photo" checked={Boolean(r.require_photo)} onChange={checked('reports', 'require_photo')} description="Residents must attach a photo before submitting." />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <TextField label="Photos per report" type="number" min={1} max={data.defaults.reports.max_photos} value={r.max_photos} onChange={number('reports', 'max_photos')} error={error('reports', 'max_photos')} hint={`Up to ${data.defaults.reports.max_photos}.`} />
              <TextField label="Largest photo (MB)" type="number" min={1} max={data.defaults.reports.max_photo_mb} value={r.max_photo_mb} onChange={number('reports', 'max_photo_mb')} error={error('reports', 'max_photo_mb')} hint={`Up to ${data.defaults.reports.max_photo_mb} MB.`} />
              <TextField label="Shortest description" type="number" min={10} max={200} value={r.min_description_length} onChange={number('reports', 'min_description_length')} error={error('reports', 'min_description_length')} hint="Characters." />
            </div>
            <p className="text-xs text-muted">A location is always required. These limits do not change MENRO evidence uploads.</p>
          </fieldset>
          <fieldset className="space-y-3 border-t border-line pt-6">
            <legend className="text-base font-bold">Staff lists</legend>
            <TextField
              label="Rows per page"
              type="number"
              min={10}
              max={50}
              value={draft.pagination.per_page}
              onChange={number('pagination', 'per_page')}
              error={error('pagination', 'per_page')}
              hint="Concern lists, users, the audit log, and the municipality, catalog, and comparison tables (10 to 50)."
              className="max-w-xs"
            />
          </fieldset>
        </div>
      )
    },
    features: () => (
      <div className="space-y-6">
        <fieldset className="space-y-3">
          <legend className="text-base font-bold">Community features</legend>
          <Checkbox
            label="Challenges and missions"
            checked={Boolean(draft.features.challenges)}
            onChange={checked('features', 'challenges')}
            description="When off, residents no longer see challenges. Staff can still manage them, and scheduled challenges keep running."
          />
          <Checkbox
            label="EcoPoints, badges, and leaderboards"
            checked={Boolean(draft.features.gamification)}
            onChange={checked('features', 'gamification')}
            description="When off, residents no longer see points or rankings. Points are still recorded, so nothing is lost if you turn this back on."
          />
          <Checkbox
            label="Eco events"
            checked={Boolean(draft.features.events)}
            onChange={checked('features', 'events')}
            description="Clean-ups and tree planting residents register for. When off, residents no longer see events; staff can still plan them and check people in."
          />
          <Checkbox
            label="Gallery"
            checked={Boolean(draft.features.gallery)}
            onChange={checked('features', 'gallery')}
            description="Photos and videos of places people cleaned, and photo contest entries. When off, residents can no longer browse or post; staff can still review posts, and contest winners stay on their challenge pages."
          />
          <Checkbox
            label="Eco pets"
            checked={Boolean(draft.features.pets)}
            onChange={checked('features', 'pets')}
            description="A dog or cat residents raise with their EcoPoints, which follows them around the app with encouragement. Also hidden while EcoPoints are off. When off, pets are kept, so nothing is lost if you turn this back on."
          />
        </fieldset>
        <fieldset className="space-y-3 border-t border-line pt-6">
          <legend className="text-base font-bold">Notifications</legend>
          <Checkbox label="Tell MENRO administrators about new reports" checked={Boolean(draft.notifications.notify_admins_on_submission)} onChange={checked('notifications', 'notify_admins_on_submission')} />
          <Checkbox label="Tell residents when their report's status changes" checked={Boolean(draft.notifications.notify_reporter_on_status_change)} onChange={checked('notifications', 'notify_reporter_on_status_change')} />
        </fieldset>
        <fieldset className="space-y-3 border-t border-line pt-6">
          <legend className="text-base font-bold">Announcement banner</legend>
          <Checkbox label="Show an announcement on every page" checked={Boolean(draft.announcement.enabled)} onChange={checked('announcement', 'enabled')} description="For maintenance windows, outages, or campaigns. People can dismiss it." />
          <TextareaField label="Announcement" rows={2} maxLength={280} value={draft.announcement.message ?? ''} onChange={text('announcement', 'message')} error={error('announcement', 'message')} />
          <SelectField
            label="Style"
            value={draft.announcement.tone}
            onChange={text('announcement', 'tone')}
            options={[
              { value: 'info', label: 'Information' },
              { value: 'attention', label: 'Warning' },
            ]}
            className="max-w-xs"
          />
        </fieldset>
      </div>
    ),
    security: () => (
      <div className="space-y-6">
        <fieldset className="space-y-3">
          <legend className="text-base font-bold">Signing in</legend>
          <Checkbox
            label="Require two-factor authentication for staff and administrators"
            checked={Boolean(draft.security.staff_two_factor)}
            onChange={checked('security', 'staff_two_factor')}
            description="When on, MENRO staff, district and MENRO administrators, and system administrators must set up an authenticator app before they can use staff tools, and enter a code each time they sign in. When off, staff and administrators sign in with their password (or Google) alone, even if they set up an app. Residents who turned it on for themselves are still asked for their code."
          />
          {!draft.security.staff_two_factor && (
            <Notice tone="attention">Without two-factor, a stolen or guessed password is enough to open a staff account.</Notice>
          )}
        </fieldset>
        <fieldset className="space-y-2 border-t border-line pt-6">
          <legend className="text-base font-bold">Repeated failed sign-ins</legend>
          <p className="text-sm text-muted">
            Always on. After 3 wrong passwords for one address, sign-in asks for a human check (when Cloudflare Turnstile is configured); after 5 within 10 minutes, that address is locked for 10 minutes. Each device is also limited to 5 tries a minute per address and 20 a minute overall, and authenticator codes to 5 tries.
          </p>
        </fieldset>
      </div>
    ),
    appearance: () => (
      <fieldset className="space-y-3">
        <legend className="text-base font-bold">Default appearance</legend>
        <p className="text-sm text-muted">
          Used by everyone who has not chosen light or dark mode themselves. People who picked a mode keep it; changing this never overrides their choice.
        </p>
        {[
          ['system', 'Match the device', 'Light or dark, following each device’s setting.'],
          ['light', 'Light', 'Light mode unless someone chooses otherwise.'],
          ['dark', 'Dark', 'Dark mode unless someone chooses otherwise.'],
        ].map(([value, label, description]) => (
          <label key={value} className="flex cursor-pointer items-start gap-3 rounded-xl p-3 ring-1 ring-line has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-200">
            <input type="radio" name="default_mode" value={value} checked={draft.appearance.default_mode === value} onChange={() => set('appearance', 'default_mode')(value)} className="mt-1 size-4 accent-primary" />
            <span>
              <span className="block text-sm font-semibold text-ink">{label}</span>
              <span className="block text-xs text-muted">{description}</span>
            </span>
          </label>
        ))}
      </fieldset>
    ),
  }

  return (
    <form
      noValidate
      onSubmit={(event) => {
        event.preventDefault()
        if (!blocked) save.mutate()
      }}
      className="space-y-5"
    >
      <Card>
        <div className="space-y-5">
          <FormError error={save.error} />
          {fields[tab.value]()}
        </div>
      </Card>

      {tab.value === 'branding' && (
        <Card>
          <BrandingAssets assets={data.assets} />
        </Card>
      )}

      <div className="sticky bottom-20 z-10 flex flex-col gap-3 rounded-xl bg-surface/95 p-3 shadow-[var(--shadow-raised)] ring-1 ring-line backdrop-blur sm:flex-row sm:items-center sm:justify-between lg:bottom-4">
        <p className="text-xs text-muted">
          {blocked
            ? 'Fix the colours marked above before saving.'
            : dirty
              ? 'You have unsaved changes.'
              : changed
                ? `Last changed ${formatDateTime(changed.updated_at)}${changed.updated_by ? ` by ${changed.updated_by}` : ''}.`
                : 'Using the defaults.'}
        </p>
        <div className="flex flex-wrap gap-2">
          <Button variant="ghost" icon={RotateCcw} onClick={() => setConfirmReset(true)}>
            Restore defaults
          </Button>
          <Button variant="secondary" disabled={!dirty || save.isPending} onClick={() => setDraft(saved)}>
            Cancel
          </Button>
          <Button type="submit" icon={Save} loading={save.isPending} disabled={!dirty || blocked}>
            Save changes
          </Button>
        </div>
      </div>

      <ConfirmDialog
        open={confirmReset}
        onClose={() => setConfirmReset(false)}
        onConfirm={() => reset.mutate()}
        loading={reset.isPending}
        tone="danger"
        title={`Restore ${tab.label.toLowerCase()} defaults?`}
        message={tab.value === 'branding' ? 'Text settings return to the defaults. Uploaded logos are kept; remove them individually.' : 'Every setting on this tab returns to its default.'}
        confirmLabel="Restore defaults"
      />
    </form>
  )
}

/**
 * System settings for platform administrators: branding, colours, maps,
 * report rules, features, and the default appearance. The server checks
 * every value and records every change in the audit log.
 */
export function SettingsPage() {
  useDocumentTitle('System settings')
  const [params, setParams] = useSearchParams()
  const tab = TABS.find((item) => item.value === params.get('tab')) ?? TABS[0]

  const settings = useQuery({
    queryKey: ['admin', 'settings'],
    queryFn: () => api.get('/admin/settings').then((response) => response.data),
  })

  return (
    <div className="space-y-5">
      <PageHeader title="System settings" subtitle="Branding, colours, maps, and features for every municipality. Changes are recorded in the audit log." />
      <Tabs tabs={TABS} value={tab.value} onChange={(value) => setParams({ tab: value }, { replace: true })} label="Settings sections" />
      {settings.isLoading ? (
        <PageLoader label="Loading settings" />
      ) : settings.isError ? (
        <ErrorState error={settings.error} onRetry={settings.refetch} />
      ) : (
        <SettingsForm key={tab.value} tab={tab} data={settings.data} />
      )}
    </div>
  )
}
