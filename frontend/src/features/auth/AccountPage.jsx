import { BellRing, KeyRound, Link2, Lock, Mail, MonitorSmartphone, Palette, ShieldCheck, Smartphone, UserRound } from 'lucide-react'
import { useId } from 'react'
import { AppearanceOptions } from '../../components/layout/AppearanceMenu'
import { Avatar } from '../../components/ui/brand'
import { Card } from '../../components/ui/Card'
import { PageHeader } from '../../components/ui/navigation'
import { Scenery } from '../../components/ui/Scenery'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { ROLE_LABELS, roleScope } from '../../lib/status'
import { PushSettings } from '../notifications/PushSettings'
import { PasswordForm, ProfileForm, RoleSummary } from './AccountForms'
import { EmailChangeForm, LinkedAccounts, SignedInDevices, TwoFactorSettings } from './SecuritySettings'

function IdentityBanner({ user }) {
  const roles = user?.roles ?? []
  const scopes = [...new Set(roles.map(roleScope))]

  return (
    <section aria-label="Signed-in account" className="surface-hero rounded-[var(--radius-card)] p-5 shadow-[var(--shadow-raised)] sm:p-6">
      <Scenery sun={false} className="absolute inset-y-0 right-0 -z-10 hidden h-full w-[26rem] [mask-image:linear-gradient(to_right,transparent,black_40%)] md:block" />
      <div className="flex items-center gap-4">
        <Avatar name={user?.name} size="lg" className="size-16 text-xl ring-4 ring-white/30" />
        <div className="min-w-0 flex-1">
          <p className="truncate font-display text-xl font-bold text-white sm:text-2xl">{user?.name}</p>
          <p className="truncate text-sm text-white/85">{user?.email}</p>
          <ul aria-label="Roles and scope" className="mt-3 flex flex-wrap gap-2 text-xs font-semibold text-white">
            {roles.map((role, index) => (
              <li key={`${role.slug}-${index}`} className="rounded-full bg-white/15 px-2.5 py-1 ring-1 ring-white/25 backdrop-blur-sm">
                {ROLE_LABELS[role.slug] ?? role.label}
              </li>
            ))}
            {scopes.length > 0 && (
              <li className="inline-flex items-center gap-1.5 rounded-full bg-forest-950/30 px-2.5 py-1 backdrop-blur-sm">
                <Lock aria-hidden="true" className="size-3.5 shrink-0" />
                {scopes.join(' · ')}
              </li>
            )}
          </ul>
        </div>
      </div>
    </section>
  )
}

/** Settings row: what the section is for on the left, its form on the right. */
function SettingsSection({ icon: Icon, title, description, children }) {
  const id = useId()

  return (
    <section aria-labelledby={id} className="grid grid-cols-1 gap-4 py-6 first:pt-0 last:pb-0 lg:grid-cols-[16rem_minmax(0,1fr)] lg:gap-10 xl:grid-cols-[18rem_minmax(0,1fr)]">
      <div className="flex items-start gap-3 lg:block lg:pt-1">
        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-50 to-lagoon-100 text-brand-700">
          <Icon aria-hidden="true" className="size-5" />
        </span>
        <div className="min-w-0 lg:mt-3">
          <h2 id={id} className="text-base leading-6 font-bold">
            {title}
          </h2>
          <p className="mt-0.5 text-sm leading-6 text-muted">{description}</p>
        </div>
      </div>
      <Card className="self-start">{children}</Card>
    </section>
  )
}

export function AccountPage() {
  useDocumentTitle('Account settings')
  const { user } = useAuth()

  return (
    <div className="min-w-0 space-y-6">
      <PageHeader title="Account settings" subtitle="Your profile, sign-in security, and assigned access" />
      <IdentityBanner user={user} />
      <div className="divide-y divide-line">
        <SettingsSection icon={UserRound} title="Profile" description="Your name and contact details as other MENRO personnel see them.">
          <ProfileForm showResidence={false} />
        </SettingsSection>
        <SettingsSection icon={Mail} title="Email address" description="Where sign-in and account notices go. A new address confirms through a link before it is used.">
          <EmailChangeForm />
        </SettingsSection>
        <SettingsSection
          icon={KeyRound}
          title="Password"
          description={
            user?.has_password === false
              ? 'Choose a password you do not use anywhere else.'
              : 'Enter your current password, then choose a new one you do not use anywhere else.'
          }
        >
          <PasswordForm />
        </SettingsSection>
        <SettingsSection icon={Smartphone} title="Two-factor authentication" description="A code from your phone at every sign-in, so a stolen password alone cannot open your account.">
          <TwoFactorSettings />
        </SettingsSection>
        <SettingsSection icon={Link2} title="Linked accounts" description="Other ways to sign in to this account.">
          <LinkedAccounts />
        </SettingsSection>
        <SettingsSection icon={MonitorSmartphone} title="Signed-in devices" description="Sign out a device you no longer use or do not recognize.">
          <SignedInDevices />
        </SettingsSection>
        <SettingsSection icon={BellRing} title="Push notifications" description="New reports, status changes, and events on this phone or computer, even when EcoMap is closed.">
          <PushSettings />
        </SettingsSection>
        <SettingsSection icon={Palette} title="Appearance" description="Light, dark, or matching your device. Saved to your account.">
          <AppearanceOptions />
        </SettingsSection>
        <SettingsSection icon={ShieldCheck} title="Access" description="Roles are assigned by administrators. Every request is checked on the server.">
          <RoleSummary />
        </SettingsSection>
      </div>
    </div>
  )
}
