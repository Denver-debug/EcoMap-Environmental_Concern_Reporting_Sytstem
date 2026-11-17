/**
 * Thin fetch wrapper for the Laravel API.
 *
 * - Cookie-based Sanctum authentication (credentials: 'include').
 * - Fetches the CSRF cookie once and sends it back as X-XSRF-TOKEN.
 * - Accepts plain objects (sent as JSON) or FormData (file uploads).
 * - Throws ApiError with Laravel validation errors attached.
 * - Gives up after 30 s (2 min for uploads) with ApiError 408.
 * - On 423 (a sensitive action that needs a recent sign-in), asks the user
 *   to confirm it is them, then sends the request once more.
 */

import { systemName } from './branding'

const BASE_URL = (import.meta.env.VITE_API_BASE_URL ?? '').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(status, message, errors = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }

  /** First message for a field, e.g. error.field('email'). */
  field(name) {
    const messages = this.errors?.[name]
    return Array.isArray(messages) ? messages[0] : undefined
  }
}

const DEFAULT_MESSAGES = {
  401: 'Your session has ended. Please sign in again.',
  403: 'You do not have permission to do that.',
  404: 'We could not find that record.',
  419: 'Your session expired. Please try again.',
  422: 'Please check the highlighted fields.',
  423: 'Confirm it is you to continue.',
  429: 'Too many attempts. Please wait a moment and try again.',
}

/**
 * Likely causes, shown in development builds only. The Vite proxy answers
 * 502 when the Laravel API is not running; Laravel answers 500 when, for
 * example, MySQL is stopped.
 */
const DEVELOPMENT_HINTS = {
  unreachable: 'Development: the Laravel API did not respond. Start it with `php artisan serve` in backend/.',
  server: 'Development: see backend/storage/logs/laravel.log (is MySQL running?).',
}

function withHint(message, hint) {
  return import.meta.env.DEV ? `${message} ${DEVELOPMENT_HINTS[hint]}` : message
}

/** The error for a failed request. Server error details are never shown. */
function failure(status, data) {
  const name = systemName()
  if (status === 0) return new ApiError(0, withHint(`Unable to reach ${name}. Check your connection and try again.`, 'unreachable'))
  if (status === 408) return new ApiError(408, withHint(`${name} is taking too long to respond. Please try again.`, 'server'))
  if (status === 502 || status === 504) return new ApiError(status, withHint(`${name} is temporarily unavailable. Please try again in a moment.`, 'unreachable'))
  // A 503 can carry a specific reason (e.g. the routing service is down);
  // Laravel's maintenance-mode response only says "Service Unavailable".
  const reason = data?.message && data.message !== 'Service Unavailable' ? data.message : null
  if (status === 503) return new ApiError(status, reason ?? `${name} is temporarily unavailable. Please try again in a moment.`)
  if (status >= 500) return new ApiError(status, withHint('Something went wrong on our side. Please try again.', 'server'))

  const message = status === 404 ? DEFAULT_MESSAGES[404] : (data?.message ?? DEFAULT_MESSAGES[status] ?? 'The request could not be completed.')
  return new ApiError(status, message, data?.errors ?? {})
}

/** Longest wait before a request fails, so a stuck request never spins forever. */
const TIMEOUT_MS = 30_000
const UPLOAD_TIMEOUT_MS = 120_000

/**
 * A signal that aborts when the caller's signal does or when `timeout`
 * passes. Call `clear()` once the response body has been read.
 */
function deadline(signal, timeout) {
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(new DOMException('The request timed out.', 'TimeoutError')), timeout)
  const forward = () => controller.abort(signal.reason)

  if (signal?.aborted) forward()
  else signal?.addEventListener('abort', forward, { once: true })

  return {
    signal: controller.signal,
    timedOut: () => controller.signal.reason?.name === 'TimeoutError',
    clear: () => {
      clearTimeout(timer)
      signal?.removeEventListener('abort', forward)
    },
  }
}

let csrfPromise = null

/** Set by ConfirmIdentityProvider: resolves once the user confirms, rejects if they cancel. */
let confirmIdentity = null

/** Register the identity prompt; returns a function that unregisters it. */
export function setIdentityConfirmer(handler) {
  confirmIdentity = handler
  return () => {
    if (confirmIdentity === handler) confirmIdentity = null
  }
}

function readCookie(name) {
  const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : null
}

export function ensureCsrfCookie(force = false) {
  if (force || !csrfPromise || !readCookie('XSRF-TOKEN')) {
    const limit = deadline(undefined, TIMEOUT_MS)
    const attempt = fetch(`${BASE_URL}/sanctum/csrf-cookie`, {
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: limit.signal,
    })
      .then(
        (response) => {
          if (!response.ok) throw failure(response.status)
        },
        () => {
          throw failure(limit.timedOut() ? 408 : 0)
        },
      )
      .finally(limit.clear)
    // A failed attempt is not reused, so the next request tries again.
    attempt.catch(() => {
      if (csrfPromise === attempt) csrfPromise = null
    })
    csrfPromise = attempt
  }
  return csrfPromise
}

function buildQuery(params) {
  if (!params) return ''
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    if (Array.isArray(value)) {
      if (value.length) search.set(key, value.join(','))
      return
    }
    search.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value))
  })
  const query = search.toString()
  return query ? `?${query}` : ''
}

async function request(method, path, { body, params, signal, timeout, retry = true, confirm = true } = {}) {
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
  const unsafe = method !== 'GET' && method !== 'HEAD'

  if (unsafe) {
    await ensureCsrfCookie()
    const token = readCookie('XSRF-TOKEN')
    if (token) headers['X-XSRF-TOKEN'] = token
  }

  let payload
  if (body instanceof FormData) {
    payload = body
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }

  const limit = deadline(signal, timeout ?? (body instanceof FormData ? UPLOAD_TIMEOUT_MS : TIMEOUT_MS))
  try {
    let response
    try {
      response = await fetch(`${BASE_URL}/api${path}${buildQuery(params)}`, {
        method,
        headers,
        body: payload,
        credentials: 'include',
        signal: limit.signal,
      })
    } catch (error) {
      if (limit.timedOut()) throw failure(408)
      if (error?.name === 'AbortError') throw error
      throw failure(0)
    }

    if (response.status === 419 && retry) {
      await ensureCsrfCookie(true)
      return request(method, path, { body, params, signal, timeout, retry: false, confirm })
    }

    if (response.status === 204) return null

    const contentType = response.headers.get('content-type') ?? ''
    const data = contentType.includes('application/json') ? await response.json().catch(() => null) : null

    // Reading the body can also be cut short by the deadline or the caller.
    if (limit.timedOut()) throw failure(408)
    if (signal?.aborted) throw signal.reason

    if (response.status === 423 && confirm && confirmIdentity) {
      // The user may take a while to type a password; this request's deadline no longer applies.
      limit.clear()
      try {
        await confirmIdentity()
      } catch {
        throw failure(423, data)
      }
      return request(method, path, { body, params, signal, timeout, retry, confirm: false })
    }

    if (!response.ok) throw failure(response.status, data)

    return data
  } finally {
    limit.clear()
  }
}

/**
 * Resolves once the session may perform sensitive actions, prompting the
 * user first if needed. For flows that leave the page (linking Google).
 */
export function ensureConfirmed() {
  return request('GET', '/auth/confirmation')
}

export const api = {
  get: (path, params, options) => request('GET', path, { params, ...options }),
  post: (path, body, options) => request('POST', path, { body, ...options }),
  put: (path, body, options) => request('PUT', path, { body, ...options }),
  patch: (path, body, options) => request('PATCH', path, { body, ...options }),
  delete: (path, options) => request('DELETE', path, options),
}

/** Absolute URL for a file served by the API (evidence, CSV export). */
export function apiUrl(path, params) {
  const normalized = path.startsWith('/api') ? path : `/api${path}`
  return `${BASE_URL}${normalized}${buildQuery(params)}`
}

/**
 * Where to send the browser to sign in with a provider such as Google. A
 * full-page navigation, not a fetch: the provider's pages must take over.
 */
export function oauthUrl(provider, params) {
  return `${BASE_URL}/oauth/${provider}/redirect${buildQuery(params)}`
}

/** Convert a plain object into FormData, including file arrays. */
export function toFormData(values) {
  const form = new FormData()
  Object.entries(values).forEach(([key, value]) => {
    if (value === undefined || value === null) return
    if (Array.isArray(value)) {
      value.forEach((item) => form.append(`${key}[]`, item))
    } else if (typeof value === 'boolean') {
      form.append(key, value ? '1' : '0')
    } else {
      form.append(key, value)
    }
  })
  return form
}
