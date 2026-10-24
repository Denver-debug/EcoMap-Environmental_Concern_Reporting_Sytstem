import { PageHeader } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { PasswordForm, ProfileForm, RoleSummary } from './AccountForms'

export function AccountPage() {
  useDocumentTitle('Account settings')

  return (
    <div className="min-w-0 space-y-5">
      <PageHeader title="Account settings" subtitle="Your profile, password, and assigned access" />
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div className="min-w-0 space-y-5">
          <ProfileForm showResidence={false} />
          <PasswordForm />
        </div>
        <RoleSummary />
      </div>
    </div>
  )
}
