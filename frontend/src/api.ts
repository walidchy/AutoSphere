import { useQuery } from '@tanstack/react-query'
import type { InboxNotice, Meta, Page, User } from './types'

export class ApiError extends Error {
  readonly status: number
  readonly fields: Record<string, string[]>
  readonly requestId?: string
  readonly connection?: 'offline' | 'timeout' | 'network'

  constructor(status: number, message: string, fields: Record<string, string[]> = {},
    requestId?: string, connection?: 'offline' | 'timeout' | 'network') {
    super(message)
    this.status = status
    this.fields = fields
    this.requestId = requestId
    this.connection = connection
  }
}

let csrfRequest: Promise<Response> | undefined

const csrfCookie = () => document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1]

async function fetchTimed(path: string, options: RequestInit) {
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), 15_000)
  try {
    return await fetch(path, { ...options, signal: controller.signal })
  } catch {
    const connection = !navigator.onLine ? 'offline' : controller.signal.aborted ? 'timeout' : 'network'
    throw new ApiError(0, 'Connection interrupted.', {}, undefined, connection)
  } finally {
    clearTimeout(timer)
  }
}

async function sessionToken(refresh = false) {
  if (refresh || !csrfCookie()) {
    csrfRequest ??= fetchTimed('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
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
  const send = () => fetchTimed('/api/v1' + path, {
    method, headers, credentials: 'same-origin', body: multipart ? body : body === undefined ? undefined : JSON.stringify(body),
  })
  let response = await send()
  if (method !== 'GET' && response.status === 419) {
    headers['X-XSRF-TOKEN'] = await sessionToken(true)
    response = await send()
  }
  if (response.status === 204) return undefined as T
  const data = await response.json().catch(() => null)
  if (!response.ok) {
    const reference = response.headers.get('X-Request-Id')
    throw new ApiError(response.status, data?.message || 'We could not complete the request.', data?.errors,
      reference && /^[a-z0-9_-]{1,80}$/i.test(reference) ? reference : undefined)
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

export const useInbox = (page: number, user?: User | null, poll = false) => useQuery({
  queryKey: ['inbox', user?.id, user?.role, user?.branch_id, page], enabled: !!user,
  queryFn: () => api<Page<InboxNotice> & { unread: number }>('/account/notifications?page=' + page),
  staleTime: 30_000, refetchInterval: poll ? 60_000 : false,
})

export const useMeta = () => useQuery({ queryKey: ['meta'], queryFn: () => api<Meta>('/catalog/meta'), staleTime: 60_000 })

const errorText = {
  en: { offline: 'You’re offline. Reconnect to continue.', timeout: 'The request timed out. Check the current status before retrying.',
    network: 'The connection was interrupted. Check your internet connection.', session: 'Your session expired. Sign in again.',
    server: 'AutoSphere is temporarily unavailable. Try again in a moment.' },
  fr: { offline: 'Vous êtes hors ligne. Reconnectez-vous pour continuer.', timeout: 'Le délai est dépassé. Vérifiez le statut avant de réessayer.',
    network: 'La connexion a été interrompue. Vérifiez votre connexion Internet.', session: 'Votre session a expiré. Reconnectez-vous.',
    server: 'AutoSphere est temporairement indisponible. Réessayez dans un instant.' },
  ar: { offline: 'أنت غير متصل. اتصل بالإنترنت للمتابعة.', timeout: 'انتهت مهلة الطلب. تحقق من حالة العملية قبل إعادة المحاولة.',
    network: 'انقطع الاتصال. تحقق من اتصالك بالإنترنت.', session: 'انتهت جلستك. سجّل الدخول مجددًا.',
    server: 'أوتوسفير غير متاحة مؤقتًا. حاول مجددًا بعد قليل.' },
}

export function message(error: unknown, language: keyof typeof errorText = 'en') {
  const text = errorText[language]
  if (error instanceof ApiError) {
    if (error.connection) return text[error.connection]
    if (error.status >= 500) return text.server
    if ([401, 419].includes(error.status)) return text.session
    return Object.values(error.fields).flat()[0] || error.message
  }
  return text.server
}
