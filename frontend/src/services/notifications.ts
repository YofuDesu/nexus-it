import { AuthApiError, initializeCsrf } from './authService'

export interface InboxItem {
  id: number
  ticket_id: number | null
  applicant_id?: number
  event: string
  message: string
  created_at: string
  read_at: string | null
}

export interface InboxPage {
  data: InboxItem[]
  meta: {
    current_page: number
    last_page: number
    total: number
    per_page: number
    unread_count: number
  }
}

const base = '/api/notifications'

async function request<T>(path: string, options: RequestInit): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  const response = await fetch(base + path, {
    ...options,
    headers,
    cache: 'no-store',
    credentials: 'same-origin',
  })
  if (!response.ok) {
    const message =
      response.status === 401 || response.status === 419
        ? 'Session expired. Reload and sign in again.'
        : response.status === 404
          ? 'This notification is no longer available.'
          : 'Could not update notifications. Please try again.'
    throw new AuthApiError(message, response.status)
  }
  return response.json()
}

export function getInbox(query: string, signal: AbortSignal) {
  return request<InboxPage>('?' + query, { signal })
}

export function getUnreadCount(signal: AbortSignal) {
  return request<{ unread_count: number }>('/unread-count', { signal })
}

export async function markRead(id: number | 'all') {
  const token = await initializeCsrf()
  return request<{ updated: number; unread_count: number }>(
    id === 'all' ? '/read-all' : '/' + id + '/read',
    { method: 'PATCH', headers: { 'X-XSRF-TOKEN': token } },
  )
}
