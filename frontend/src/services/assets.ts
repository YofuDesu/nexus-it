import { initializeCsrf } from './authService'

export const statusColors = {
  available: 'text-emerald-300',
  assigned: 'text-blue-300',
  shared: 'text-violet-300',
  maintenance: 'text-amber-300',
  retired: 'text-slate-400',
}
export type Status = keyof typeof statusColors
export const statuses = Object.keys(statusColors) as Status[]
export const conditions = ['good', 'fair', 'damaged', 'unusable'] as const
export interface Option {
  id: number
  name: string
}
export interface Options {
  categories: Option[]
  locations: (Option & { code: string; site: string })[]
}
export interface Asset {
  id: number
  asset_tag: string
  name: string
  manufacturer: string
  model: string
  category: Option
  location: Option & { code: string }
  status: Status
  condition: (typeof conditions)[number]
  serial_number?: string | null
  purchase_cost?: string | null
  purchased_on?: string | null
  warranty_expires_on?: string | null
  created_at?: string
  updated_at?: string
}
export interface AssetPage {
  data: Asset[]
  meta: {
    current_page: number
    last_page: number
    total: number
    per_page: number
  }
}
export interface Summary {
  total: number
  statuses: Record<Status, number>
}
export function assetUrl(id: string | undefined) {
  return id && /^[1-9]\d*$/.test(id) && Number.isSafeInteger(Number(id))
    ? '/api/assets/' + id
    : null
}

export class SaveError extends Error {
  fields: Record<string, string[]>
  constructor(message: string, fields: Record<string, string[]> = {}) {
    super(message)
    this.fields = fields
  }
}

// Build PATCH from editable differences only. Blank optional fields clear to null.
export function changes(form: FormData, asset?: Asset) {
  const values: Record<string, string | number | null> = {}
  const fields = [
    'name',
    'manufacturer',
    'model',
    'category_id',
    'serial_number',
    'purchased_on',
    'warranty_expires_on',
    'purchase_cost',
  ]
  if (!asset) fields.push('asset_tag', 'condition', 'location_id')
  const original: Record<string, unknown> = {
    ...asset,
    category_id: asset?.category.id,
  }
  for (const key of fields) {
    const text = String(form.get(key) ?? '').trim()
    const value = key.endsWith('_id') ? Number(text) : text || null
    if (!asset || (original[key] ?? null) !== value) values[key] = value
  }
  return values
}
export async function saveAsset(
  values: ReturnType<typeof changes>,
  id?: number,
) {
  const token = await initializeCsrf()
  const response = await fetch(id ? '/api/assets/' + id : '/api/assets', {
    method: id ? 'PATCH' : 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify(values),
  })
  const body = await response.json().catch(() => null)
  if (response.status === 422)
    throw new SaveError(
      body?.message || 'Review the highlighted fields.',
      body?.errors,
    )
  const messages: Record<number, string> = {
    401: 'Session expired. Sign in again.',
    403: 'You do not have permission to save equipment.',
    404: 'This asset no longer exists.',
    409: 'This asset is now read-only. Reload the record.',
    419: 'Session token expired. Submit again.',
    429: 'Too many requests. Please wait and try again.',
  }
  if (!response.ok || !Number.isSafeInteger(body?.data?.id))
    throw new SaveError(
      messages[response.status] ||
        'Unable to confirm the save. Check inventory before retrying.',
    )
  return body.data.id as number
}
