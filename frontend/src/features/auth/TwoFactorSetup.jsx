import { Check, Copy, Download, KeyRound, ShieldCheck, Smartphone } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { isMobileAgent } from '../../lib/devices'

/** The secret in groups of four, easier to type into an app by hand. */
function grouped(secret) {
  return (secret ?? '').match(/.{1,4}/g)?.join(' ') ?? ''
}

/**
 * Recovery codes, shown once: copy, download, or write them down. Each one
 * signs in once when the phone is not at hand.
 */
export function RecoveryCodes({ codes, onDone, doneLabel = 'I saved my recovery codes' }) {
  const { branding } = useSettings()
  const [copied, setCopied] = useState(false)
  const text = codes.join('\n')

  async function copy() {
    try {
      await navigator.clipboard.writeText(text)
      setCopied(true)
    } catch {
      setCopied(false)
    }
  }

  function download() {
    const blob = new Blob([`${branding?.name ?? 'EcoMap'} recovery codes\nEach code works once.\n\n${text}\n`], { type: 'text/plain' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'recovery-codes.txt'
    link.click()
    URL.revokeObjectURL(url)
  }

  return (
    <div className="space-y-4">
      <Notice tone="attention" title="Save these recovery codes now">
        Each code signs you in once if you lose your phone. They are shown only this time; keep them somewhere safe, not on the same phone.
      </Notice>
      <ul aria-label="Recovery codes" className="grid grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-2 rounded-xl bg-canvas-raised p-3 font-mono text-sm ring-1 ring-line">
        {codes.map((code) => (
          <li key={code} className="text-center tracking-wide whitespace-nowrap">
            {code}
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" size="sm" icon={copied ? Check : Copy} onClick={copy}>
          {copied ? 'Copied' : 'Copy'}
        </Button>
        <Button variant="secondary" size="sm" icon={Download} onClick={download}>
          Download
        </Button>
      </div>
      {onDone && (
        <div className="flex justify-end border-t border-line pt-4">
          <Button icon={Check} onClick={onDone}>
            {doneLabel}
          </Button>
        </div>
      )}
    </div>
  )
}

/**
 * Turn on two-factor: scan the QR code (or type the key) in an
 * authenticator app, enter its code, then save the recovery codes.
 * `onDone` runs after the codes are saved.
 */
export function TwoFactorSetup({ onDone, onCancel }) {
  const { refreshUser } = useAuth()
  const codeRef = useRef(null)
  const [setup, setSetup] = useState(null)
  const [code, setCode] = useState('')
  const [recoveryCodes, setRecoveryCodes] = useState(null)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const started = useRef(false)

  useEffect(() => {
    // Once only: React's development double render must not create two secrets.
    if (started.current) return
    started.current = true
    api
      .post('/profile/two-factor')
      .then((response) => setSetup(response.data))
      .catch(setError)
  }, [])

  useEffect(() => {
    if (setup) codeRef.current?.focus()
  }, [setup])

  async function confirm(event) {
    event.preventDefault()
    setBusy(true)
    setError(null)

    try {
      const response = await api.post('/profile/two-factor/confirm', { code })
      setRecoveryCodes(response.data.recovery_codes)
      refreshUser()
    } catch (caught) {
      setError(caught)
    } finally {
      setBusy(false)
    }
  }

  if (recoveryCodes) {
    return (
      <div className="space-y-4">
        <p className="flex items-center gap-2 font-semibold text-brand-700">
          <ShieldCheck aria-hidden="true" className="size-5" />
          Two-factor authentication is on.
        </p>
        <RecoveryCodes codes={recoveryCodes} onDone={onDone} />
      </div>
    )
  }

  if (!setup) {
    return error ? (
      <div className="space-y-3">
        <Notice tone="danger">{error.message}</Notice>
        {onCancel && (
          <Button variant="secondary" onClick={onCancel}>
            Back
          </Button>
        )}
      </div>
    ) : (
      <p className="text-sm text-muted">Preparing your setup code…</p>
    )
  }

  return (
    <form onSubmit={confirm} className="space-y-4" noValidate>
      <ol className="space-y-4 text-sm leading-6">
        <li>
          <p className="font-semibold">1. Add this account to an authenticator app</p>
          <p className="text-muted">Google Authenticator, Microsoft Authenticator, or any app that supports authenticator codes.</p>
          <div className="mt-3 flex flex-col items-center gap-3 sm:flex-row sm:items-start">
            <img
              src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.qr_svg)}`}
              alt="QR code to scan with your authenticator app"
              width="176"
              height="176"
              className="size-44 rounded-xl bg-white p-2 ring-1 ring-line"
            />
            <div className="min-w-0 space-y-2 text-center sm:text-left">
              <p className="text-muted">Cannot scan? Enter this key in the app instead:</p>
              <p className="font-mono text-sm font-semibold break-all text-ink select-all">{grouped(setup.secret)}</p>
              {isMobileAgent(navigator.userAgent) && (
                <Button href={setup.otpauth_url} variant="secondary" size="sm" icon={Smartphone}>
                  Open in authenticator app
                </Button>
              )}
            </div>
          </div>
        </li>
        <li>
          <p className="font-semibold">2. Enter the 6-digit code the app shows</p>
          <TextField
            ref={codeRef}
            label="Authenticator code"
            name="code"
            icon={KeyRound}
            placeholder="123456"
            autoComplete="one-time-code"
            inputMode="numeric"
            required
            inputClassName="font-mono tracking-[0.3em]"
            value={code}
            onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
            error={error?.field?.('code')}
            className="mt-2 max-w-xs"
          />
        </li>
      </ol>
      {error && !error.field?.('code') && <Notice tone="danger">{error.message}</Notice>}
      <div className="flex justify-end gap-2 border-t border-line pt-4">
        {onCancel && (
          <Button variant="ghost" onClick={onCancel} disabled={busy}>
            Cancel
          </Button>
        )}
        <Button type="submit" loading={busy} disabled={code.length !== 6} icon={ShieldCheck}>
          Turn on two-factor
        </Button>
      </div>
    </form>
  )
}
