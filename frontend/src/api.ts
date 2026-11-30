import { useQuery } from '@tanstack/react-query'
import type { Meta, User } from './types'

export class ApiError extends Error {
  readonly status: number
  readonly fields: Record<string, string[]>

  constructor(status: number, message: string, fields: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.fields = fields
  }
}

let csrfRequest: Promise<Response> | undefined

const csrfCookie = () => document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1]

async function sessionToken() {
  if (!csrfCookie()) {
    csrfRequest ??= fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    try {
      const response = await csrfRequest
      if (!response.ok) throw new ApiError(response.status, 'Could not create a secure session.')
    } finally {
      csrfRequest = undefined
    }
  }
  const value = csrfCookie()
  if (!value) throw new ApiError(419, 'This browser could not open a secure session.')
  return decodeURIComponent(value)
}

export async function api<T>(path: string, { method = 'GET', body }: { method?: string; body?: unknown } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json', 'Accept-Language': document.documentElement.lang || 'en' }
  if (method !== 'GET') headers['X-XSRF-TOKEN'] = await sessionToken()
  const multipart = body instanceof FormData
  if (body !== undefined && !multipart) headers['Content-Type'] = 'application/json'
  const response = await fetch('/api/v1' + path, {
    method, headers, credentials: 'same-origin', body: multipart ? body : body === undefined ? undefined : JSON.stringify(body),
  })
  if (response.status === 204) return undefined as T
  const data = await response.json().catch(() => null)
  if (!response.ok) {
    throw new ApiError(response.status, data?.message || 'We could not complete the request.', data?.errors)
  }
  if (!data) throw new ApiError(response.status, 'The server returned an unexpected response.')
  return data
}

export async function session() {
  try {
    return await api<User>('/auth/me')
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) return null
    throw error
  }
}

export const useSession = () => useQuery({ queryKey: ['session'], queryFn: session, staleTime: 45_000, retry: false })

export const useMeta = () => useQuery({ queryKey: ['meta'], queryFn: () => api<Meta>('/catalog/meta'), staleTime: 60_000 })

export function message(error: unknown) {
  if (error instanceof ApiError) return Object.values(error.fields).flat()[0] || error.message
  return error instanceof Error ? error.message : 'Something went wrong.'
}
