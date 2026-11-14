import { useSettings } from './useSettings'

/** Whether the server asks for Cloudflare Turnstile's check (a site key is configured). */
export function useCaptchaEnabled() {
  const { auth } = useSettings()
  return Boolean(auth?.captcha)
}
