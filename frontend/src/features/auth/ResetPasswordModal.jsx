import { useQueryClient } from '@tanstack/react-query'
import { Check, KeyRound, RotateCw } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { Modal } from '../../components/ui/Modal'
import { PasswordField, TextField } from '../../components/ui/inputs'
import { useCaptchaEnabled } from '../../hooks/useCaptchaEnabled'
import { api } from '../../lib/api'
import { PasswordStrength } from './PasswordStrength'

/**
 * Choose a new password with the 6-digit code emailed to `email`; every
 * session is then signed out. The code is typed in, so the email can be
 * read on another device. `sent` is true when the code was just requested.
 */
export function ResetPasswordModal({ email, sent, onClose }) {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const formId = useId()
  const codeRef = useRef(null)
  const [values, setValues] = useState({ code: '', password: '', password_confirmation: '' })
  const [error, setError] = useState(null)
  const [resent, setResent] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [resending, setResending] = useState(false)
  const captchaEnabled = useCaptchaEnabled()

  // The dialog opens after this mounts and would focus its close button.
  useEffect(() => {
    const frame = requestAnimationFrame(() => codeRef.current?.focus())
    return () => cancelAnimationFrame(frame)
  }, [])

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      await api.post('/auth/reset-password', { ...values, email })
      // Every session ends with the reset, including this browser's.
      queryClient.setQueryData(['me'], null)
      navigate('/login?reset=1', { replace: true })
    } catch (caught) {
      setError(caught)
      setSubmitting(false)
    }
  }

  async function sendNewCode() {
    // The "are you human" check lives on the page behind this dialog.
    if (captchaEnabled) {
      onClose()
      return
    }

    setResending(true)
    setError(null)
    setResent(false)

    try {
      await api.post('/auth/forgot-password', { email })
      setResent(true)
      setValues((current) => ({ ...current, code: '' }))
      codeRef.current?.focus()
    } catch (caught) {
      setError(caught)
    } finally {
      setResending(false)
    }
  }

  const address = <strong className="font-semibold break-words text-ink">{email}</strong>

  return (
    <Modal
      open
      onClose={onClose}
      size="sm"
      title="Choose a new password"
      description={
        sent ? (
          <>If an account uses {address}, we sent it a 6-digit code. It works for 60 minutes; check your spam folder if it does not arrive.</>
        ) : (
          <>Enter the 6-digit code sent to {address} and a new password.</>
        )
      }
      footer={
        <>
          <Button variant="ghost" icon={RotateCw} loading={resending} disabled={submitting} onClick={sendNewCode}>
            Send a new code
          </Button>
          <Button type="submit" form={formId} className="shine" loading={submitting} iconRight={Check}>
            Save new password
          </Button>
        </>
      }
    >
      <form id={formId} onSubmit={handleSubmit} className="space-y-3.5" noValidate>
        {resent && (
          <Notice tone="success">
            <span role="status">We sent a new code if an account uses this address. Only the newest code works.</span>
          </Notice>
        )}
        {error && !error.field?.('code') && !error.field?.('password') && <Notice tone="danger">{error.field?.('email') ?? error.message}</Notice>}
        <TextField
          ref={codeRef}
          label="Reset code"
          name="code"
          icon={KeyRound}
          placeholder="123456"
          autoComplete="one-time-code"
          inputMode="numeric"
          required
          inputClassName="font-mono tracking-[0.3em]"
          value={values.code}
          // Digits only, so a code pasted with spaces still fits.
          onChange={(event) => setValues({ ...values, code: event.target.value.replace(/\D/g, '').slice(0, 6) })}
          error={error?.field?.('code')}
        />
        <div className="space-y-2">
          <PasswordField
            label="New password"
            name="password"
            autoComplete="new-password"
            required
            value={values.password}
            onChange={(event) => setValues({ ...values, password: event.target.value })}
            error={error?.field?.('password')}
          />
          <PasswordStrength value={values.password} />
        </div>
        <PasswordField
          label="Confirm new password"
          name="password_confirmation"
          autoComplete="new-password"
          required
          value={values.password_confirmation}
          onChange={(event) => setValues({ ...values, password_confirmation: event.target.value })}
        />
      </form>
    </Modal>
  )
}
