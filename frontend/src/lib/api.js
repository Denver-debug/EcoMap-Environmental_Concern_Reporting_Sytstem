/**
 * Thin fetch wrapper for the Laravel API.
 *
 * - Cookie-based Sanctum authentication (credentials: 'include').
 * - Fetches the CSRF cookie once and sends it back as X-XSRF-TOKEN.
 * - Accepts plain objects (sent as JSON) or FormData (file uploads).
 * - Throws ApiError with Laravel validation errors attached.
 */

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

let csrfPromise = null

function readCookie(name) {
  const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : null
}

export function ensureCsrfCookie(force = false) {
  if (force || !csrfPromise || !readCookie('XSRF-TOKEN')) {
    csrfPromise = fetch(`${BASE_URL}/sanctum/csrf-cookie`, {
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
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

const DEFAULT_MESSAGES = {
  401: 'Your session has ended. Please sign in again.',
  403: 'You do not have permission to do that.',
  404: 'We could not find that record.',
  419: 'Your session expired. Please try again.',
  422: 'Please check the highlighted fields.',
  429: 'Too many attempts. Please wait a moment and try again.',
}

async function request(method, path, { body, params, signal, retry = true } = {}) {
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

  let response
  try {
    response = await fetch(`${BASE_URL}/api${path}${buildQuery(params)}`, {
      method,
      headers,
      body: payload,
      credentials: 'include',
      signal,
    })
  } catch (error) {
    if (error?.name === 'AbortError') throw error
    throw new ApiError(0, 'Unable to reach EcoMap. Check your connection and try again.')
  }

  if (response.status === 419 && retry) {
    await ensureCsrfCookie(true)
    return request(method, path, { body, params, signal, retry: false })
  }

  if (response.status === 204) return null

  const contentType = response.headers.get('content-type') ?? ''
  const data = contentType.includes('application/json') ? await response.json().catch(() => null) : null

  if (!response.ok) {
    const message =
      response.status >= 500
        ? 'Something went wrong on our side. Please try again.'
        : response.status === 404
          ? DEFAULT_MESSAGES[404]
          : (data?.message ?? DEFAULT_MESSAGES[response.status] ?? 'The request could not be completed.')
    throw new ApiError(response.status, message, data?.errors ?? {})
  }

  return data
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
