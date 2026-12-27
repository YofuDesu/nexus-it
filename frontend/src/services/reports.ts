import { priorities, statuses } from './tickets'

export const names = {
  activity: 'Activity logs',
  tickets: 'Tickets',
  assets: 'Assets',
  maintenance: 'Maintenance',
} as const

export type Report = keyof typeof names
export type Row = Record<string, string | number | null>
export interface Preview {
  data: Row[]
  summary: { group_by: string; counts: Record<string, number> }
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    timezone: string
    date_field: string
    export_limit: number
  }
}

type Field = [string, string, (readonly string[])?]
export const fields: Record<Report, Field[]> = {
  activity: [
    [
      'module',
      'Module',
      ['ticket', 'asset', 'auth', 'article', 'knowledge_category', 'report'],
    ],
    ['event', 'Event'],
    ['actor_id', 'Actor ID'],
    ['subject_id', 'Subject ID'],
  ],
  tickets: [
    ['status', 'Status', statuses],
    ['priority', 'Priority', priorities],
    ['assigned_to', 'Technician ID'],
    ['requester_id', 'Requester ID'],
    ['category_id', 'Category ID'],
  ],
  assets: [
    [
      'status',
      'Status',
      ['available', 'assigned', 'shared', 'maintenance', 'retired'],
    ],
    ['location_id', 'Location ID'],
    ['category_id', 'Category ID'],
  ],
  maintenance: [
    ['kind', 'Service type', ['preventive', 'repair', 'inspection']],
    ['outcome', 'Outcome', ['serviced', 'unrepairable']],
    ['asset_id', 'Asset ID'],
    ['technician_id', 'Technician ID'],
  ],
}

export function label(value: string) {
  if (value === 'auth') return 'Authentication'
  return value
    .replaceAll('_', ' ')
    .replace(/^./, (c) => c.toUpperCase())
    .replace(/\bid\b/g, 'ID')
}

export async function downloadReport(
  report: Report,
  query: string,
  signal: AbortSignal,
) {
  const response = await fetch('/api/reports/' + report + '/export?' + query, {
    signal,
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { Accept: 'application/json' },
  })
  if (!response.ok) {
    const errors: Record<number, string> = {
      401: 'Session expired. Reload to sign in again.',
      403: 'An administrator account is required.',
      422: 'Check your filters or narrow the date range before exporting.',
      429: 'Download limit reached. Wait a minute and try again.',
    }
    throw new Error(
      errors[response.status] ?? 'Export failed. Please try again.',
    )
  }
  if (response.headers.get('content-type')?.split(';')[0].trim() !== 'text/csv')
    throw new Error('CSV unavailable. Reload and check your session.')
  const file = await response.blob()
  if (signal.aborted) return
  const url = URL.createObjectURL(file)
  const link = document.createElement('a')
  link.download =
    response.headers
      .get('content-disposition')
      ?.match(/nexus-[a-z]+-\d{8}-\d{6}\.csv/)?.[0] ??
    'nexus-' + report + '.csv'
  link.href = url
  document.body.append(link)
  link.click()
  link.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 30000)
}
