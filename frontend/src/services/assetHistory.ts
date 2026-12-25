import { initializeCsrf } from './authService'
import type { Asset, AssetPage, Option } from './assets'
import type { TicketRow } from './tickets'

export interface RecordsPage<T> {
  data: T[]
  meta: AssetPage['meta']
}
export type LinkedAsset = Pick<Asset, 'id' | 'name' | 'asset_tag' | 'status'>
export type RelatedTicket = Pick<
  TicketRow,
  'id' | 'subject' | 'priority' | 'status'
>
export interface Activity {
  id: number
  event: string
  label: string
  created_at: string
  actor?: Option
  changes?: Record<string, unknown> | null
}
export interface Assignment {
  id: number
  custodian: Option
  issuer: Option
  receiver: Option | null
  assigned_at: string
  returned_at: string | null
  due_on: string | null
  condition_in: string | null
  condition_out: string
}
export interface Transfer {
  id: number
  from: Asset['location']
  to: Asset['location']
  actor: Option
  reason: string
  transferred_at: string
}
export async function changeLinks(
  ticket: number,
  change: { add: number[] } | { remove: number },
) {
  const token = await initializeCsrf()
  const path = '/api/tickets/' + ticket + '/assets'
  const response = await fetch(
    'remove' in change ? path + '/' + change.remove : path,
    {
      method: 'remove' in change ? 'DELETE' : 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': token,
      },
      body:
        'add' in change ? JSON.stringify({ asset_ids: change.add }) : undefined,
    },
  )
  const body = await response.json().catch(() => null)
  if (
    response.ok &&
    ('add' in change ? body?.data?.ticket_id === ticket : body?.message)
  )
    return
  const errors: Record<number, string> = {
    401: 'Sign in again to update links.',
    403: 'Access changed. Refresh this ticket to check permissions.',
    404: 'This ticket, asset or link is no longer available. Refresh the ticket.',
    409:
      'remove' in change
        ? 'Cannot unlink equipment used by maintenance or a closed ticket.'
        : 'Check for retired equipment, existing links or a closed ticket. Refresh before retrying.',
    419: 'Session expired. Reload the page.',
    422: 'Choose 1 to 25 distinct eligible assets.',
    429: 'Too many requests. Please wait before trying again.',
  }
  throw new LinkError(
    errors[response.status] ||
      'Save not confirmed. Refresh the ticket to check its links.',
  )
}
export class LinkError extends Error {}
