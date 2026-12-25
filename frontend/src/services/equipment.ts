import { initializeCsrf } from './authService'
import type { Asset, AssetPage, Option } from './assets'

export interface Work {
  id: number
  asset_id: number
  asset_tag: string
  technician: Option
  kind: 'repair' | 'preventive' | 'inspection'
  issue: string
  work_performed: string | null
  started_at: string
  completed_at: string | null
  outcome: 'serviced' | 'unrepairable' | null
  cost?: string | null
  ticket_id?: number | null
}
export interface WorkPage {
  data: Work[]
  meta: AssetPage['meta']
}
export interface Snapshot {
  id: number
  revision: number
  status: Asset['status']
  condition: Asset['condition']
  location_id: number
  maintenance: Work | null
  maintenance_id: number | null
  retirement_reason?: string
  retired_at?: string
}
export interface Custody {
  revision: number
  assignment: {
    id: number
    user_id: number
    name: string
    assigned_at: string
    due_on: string | null
  } | null
}
export const actions = {
  assignments: 'Assign equipment',
  returns: 'Record return',
  handovers: 'Hand over',
  transfers: 'Transfer location',
  maintenance: 'Start maintenance',
  update: 'Update work',
  complete: 'Complete work',
  retirement: 'Retire asset',
  'shared-deployments': 'Deploy for shared use',
  'shared-withdrawals': 'Withdraw from shared use',
}
export type Action = keyof typeof actions
export function availableActions(asset: Asset, admin: boolean): Action[] {
  if (!admin)
    return asset.status === 'maintenance' ? ['update', 'complete'] : []
  switch (asset.status) {
    case 'available':
      return [
        ...(['good', 'fair'].includes(asset.condition)
          ? ['assignments' as const]
          : []),
        'shared-deployments',
        'maintenance',
        'transfers',
        'retirement',
      ]
    case 'shared':
      return ['shared-withdrawals', 'transfers', 'maintenance']
    case 'assigned':
      return ['returns', 'handovers', 'transfers']
    case 'maintenance':
      return ['update', 'complete', 'transfers']
    case 'retired':
      return []
  }
}
export const supportsMove = (action: Action) =>
  [
    'assignments',
    'returns',
    'handovers',
    'transfers',
    'shared-deployments',
    'shared-withdrawals',
  ].includes(action)

export class OperationError extends Error {
  refresh: boolean
  constructor(message: string, refresh = false) {
    super(message)
    this.refresh = refresh
  }
}

// Keep the revision from the snapshot the operator reviewed, even after a conflict.
export function prepareOperation(
  action: Action,
  state: Snapshot,
  assignment: Custody['assignment'],
  form: FormData,
  admin: boolean,
) {
  const fields: Record<string, string | number | null> = {
    revision: state.revision,
  }
  const read = (name: string) => String(form.get(name) ?? '').trim()
  const work = state.maintenance
  let path: string = action
  if (supportsMove(action)) {
    fields.from_location_id = state.location_id
    if (read('to_location_id') || action === 'transfers') {
      fields.to_location_id = Number(read('to_location_id'))
      fields.reason = read('reason')
    }
  }
  if (action === 'returns' || action === 'handovers') {
    if (!assignment)
      throw new OperationError('Reload the current assignment.', true)
    fields.assignment_id = assignment.id
    fields.condition_in = read('condition_in')
    if (['damaged', 'unusable'].includes(read('condition_in'))) {
      fields.issue = read('issue')
      fields.technician_id = Number(read('technician_id'))
    }
  }
  if (action === 'assignments' || action === 'handovers') {
    fields.user_id = Number(read('user_id'))
    if (read('due_on')) fields.due_on = read('due_on')
  }
  if (action === 'retirement')
    fields.retirement_reason = read('retirement_reason')
  if (action === 'maintenance') {
    fields.kind = read('kind')
    fields.technician_id = Number(read('technician_id'))
    fields.issue = read('issue')
  }
  if (action === 'update' || action === 'complete') {
    if (!work) throw new OperationError('Reload the maintenance record.', true)
    path = 'maintenance/' + work.id
    const notes = read('work_performed')
    if (action === 'complete') {
      path += '/completion'
      fields.work_performed = notes
      fields.outcome = admin ? read('outcome') : 'serviced'
      if (fields.outcome === 'unrepairable')
        fields.retirement_reason = read('retirement_reason')
      else fields.condition = read('condition')
    } else {
      if (notes && notes !== work.work_performed) fields.work_performed = notes
      if (admin && read('technician_id'))
        fields.technician_id = Number(read('technician_id'))
    }
  }
  if (admin && ['maintenance', 'update', 'complete'].includes(action)) {
    const cost = read('cost') || null
    if (cost !== (work?.cost ?? null)) fields.cost = cost
    if (action !== 'complete' && !work?.ticket_id && read('ticket_id'))
      fields.ticket_id = Number(read('ticket_id'))
  }
  if (action === 'update' && Object.keys(fields).length === 1)
    throw new OperationError('Change the work record before saving.')
  return {
    url: '/api/assets/' + state.id + '/' + path,
    method: action === 'update' ? 'PATCH' : 'POST',
    fields,
  }
}

export async function submitOperation(
  request: ReturnType<typeof prepareOperation>,
) {
  const token = await initializeCsrf()
  const response = await fetch(request.url, {
    method: request.method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify(request.fields),
  })
  const result = await response.json().catch(() => null)
  if (response.status === 422) {
    const errors = Object.values(result?.errors ?? {})
      .flat()
      .join(' ')
    throw new OperationError(errors || 'Check the form fields and try again.')
  }
  if (response.status === 409)
    throw new OperationError(
      'The equipment changed or this action is no longer available. Refresh before continuing.',
      true,
    )
  if ([401, 403, 404, 419].includes(response.status))
    throw new OperationError(
      'The session, access or record changed. Refresh and check your access.',
      true,
    )
  if (!response.ok || !Number.isSafeInteger(result?.data?.revision))
    throw new OperationError(
      'Could not confirm this change. Refresh to check the record before trying again.',
      true,
    )
}
