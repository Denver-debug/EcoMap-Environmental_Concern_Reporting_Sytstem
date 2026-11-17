import { useMutation } from '@tanstack/react-query'
import { MailWarning, RefreshCw, Send } from 'lucide-react'
import { useAuth } from '../../hooks/useAuth'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'

/**
 * Shown until the signed-in user confirms their email address. Reporting
 * and missions stay locked until then; browsing works.
 */
export function VerifyEmailBanner() {
  const { user, refreshUser } = useAuth()
  const toast = useToast()

  const resend = useMutation({
    mutationFn: () => api.post('/auth/email/verification-notification'),
    onSuccess: (response) => {
      if (response?.data?.email_verified) refreshUser()
      toast.success(response?.message ?? 'Verification link sent.')
    },
    onError: (error) => toast.error(error.message),
  })

  if (!user || user.email_verified !== false) return null

  return (
    <section aria-label="Verify your email" className="border-b border-attention-100 bg-attention-50 text-attention-700">
      <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5 text-sm sm:px-6">
        <MailWarning aria-hidden="true" className="size-4 shrink-0" />
        <p className="min-w-0 flex-1 break-words">
          Confirm <strong className="font-semibold">{user.email}</strong> to report concerns and join missions. Use the link we emailed you.
        </p>
        <div className="flex gap-1">
          <button
            type="button"
            onClick={() => resend.mutate()}
            disabled={resend.isPending}
            className="inline-flex min-h-8 items-center gap-1.5 rounded-lg px-2.5 font-semibold hover:bg-black/5 disabled:opacity-60"
          >
            <Send aria-hidden="true" className="size-3.5" />
            Resend link
          </button>
          <button type="button" onClick={() => refreshUser()} className="inline-flex min-h-8 items-center gap-1.5 rounded-lg px-2.5 font-semibold hover:bg-black/5">
            <RefreshCw aria-hidden="true" className="size-3.5" />
            I&apos;ve verified
          </button>
        </div>
      </div>
    </section>
  )
}
