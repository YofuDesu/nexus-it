import { initializeCsrf } from './authService'

export const statuses = [
  'open',
  'in_progress',
  'pending',
  'resolved',
  'closed',
] as const
export const priorities = ['low', 'medium', 'high', 'urgent'] as const
export type Category = { id: number; name: string }
type Person = { id: number; name: string }
export interface TicketRow {
  id: number
  subject: string
  priority: (typeof priorities)[number]
  status: (typeof statuses)[number]
  category: Category
  requester: Person
  technician: Person | null
  created_at: string
  updated_at: string
}
export interface TicketDetails extends TicketRow {
  description: string
  resolved_at: string | null
  closed_at: string | null
}
export interface TicketPage {
  data: TicketRow[]
  meta: {
    total: number
    last_page: number
    current_page: number
    per_page: number
  }
}
export interface TicketDraft {
  subject: string
  description: string
  category_id: number
}
export type FieldErrors = Partial<Record<keyof TicketDraft, string[]>>

export class TicketError extends Error {
  fields: FieldErrors
  constructor(message: string, fields: FieldErrors = {}) {
    super(message)
    this.fields = fields
  }
}

async function readResponse<T>(response: Response): Promise<T> {
  if (!response.ok) {
    const messages: Record<number, string> = {
      401: 'Your session expired. Reload the page to sign in again.',
      403: 'You do not have permission to access this resource.',
      404: 'The requested record could not be found.',
      419: 'Your security token expired. Please submit again.',
      429: 'Too many requests. Please wait a moment and try again.',
    }
    if (response.status === 422) {
      const body = await response.json().catch(() => null)
      throw new TicketError(
        body?.message || 'Check the highlighted fields.',
        body?.errors || {},
      )
    }
    throw new TicketError(
      messages[response.status] ||
        'The service could not complete this request. Try again later.',
    )
  }
  return response.json() as Promise<T>
}

export async function getTicketData<T>(url: string, signal: AbortSignal) {
  const response = await fetch(url, {
    signal,
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  })
  return readResponse<T>(response)
}

export async function createTicket(draft: TicketDraft) {
  const token = await initializeCsrf()
  const response = await fetch('/api/tickets', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify(draft),
  })
  const result = await readResponse<{ ticket: { id: number } }>(response)
  if (!Number.isSafeInteger(result.ticket?.id))
    throw new Error('Missing ticket ID')
  return result.ticket.id
}

export interface ManagementOptions {
  can_assign: boolean
  technicians: Person[]
  statuses: TicketRow['status'][]
  priorities: TicketRow['priority'][]
}

export type TicketUpdate =
  | { action: 'assignment'; body: { assigned_to: number | null } }
  | { action: 'status'; body: { status: TicketRow['status'] } }
  | { action: 'priority'; body: { priority: TicketRow['priority'] } }

export async function updateTicket(id: number, update: TicketUpdate) {
  const token = await initializeCsrf()
  const response = await fetch(`/api/tickets/${id}/${update.action}`, {
    method: 'PATCH',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify(update.body),
  })
  if (response.status === 409) {
    const body = await response.json().catch(() => null)
    throw new TicketError(body?.message || 'This change is no longer allowed.')
  }
  return readResponse<{ message: string }>(response)
}

export type MessageChannel = 'comments' | 'notes'
export interface TicketMessage {
  id: number
  body: string
  author: Person
  created_at: string
}
export interface TicketActivity {
  id: number
  description: string
  actor: { name: string }
  created_at: string
}
export interface HistoryPage {
  data: TicketMessage[] | TicketActivity[]
  meta: TicketPage['meta']
}

export async function postTicketMessage(
  id: number,
  channel: MessageChannel,
  body: string,
  signal: AbortSignal,
) {
  const token = await initializeCsrf()
  const response = await fetch(`/api/tickets/${id}/${channel}`, {
    method: 'POST',
    signal,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify({ body }),
  })
  if (response.status === 409) {
    throw new TicketError(
      'This ticket is closed. Refresh to see its latest status.',
    )
  }
  return readResponse<{ message: string; data: TicketMessage }>(response)
}
