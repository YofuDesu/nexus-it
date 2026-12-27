import type { TicketRow, Category } from './tickets'
import type { Status } from './assets'

export interface Overview {
  generated_at: string
  pending_approvals?: number
  tickets: {
    total: number
    active: number
    urgent_active: number
    unassigned_active?: number
    statuses: Record<TicketRow['status'], number>
    priorities: Record<TicketRow['priority'], number>
    top_categories: (Category & { total: number })[]
  }
  assets: { total: number; statuses: Record<Status, number> }
  published_articles: number
  unread_notifications: number
  open_maintenance?: number
  recent_tickets: (Pick<TicketRow, 'id' | 'subject' | 'status' | 'priority'> & {
    updated_at: string | null
  })[]
}
type Counts = { created: number; resolved: number; closed: number }
export interface Trends {
  days: number
  timezone: string
  from: string
  through: string
  totals: Counts
  resolution_samples: number
  average_resolution_minutes: number | null
  daily: (Counts & { date: string })[]
}
export interface Workload {
  technicians: {
    id: number
    name: string
    active_tickets: number
    urgent_active: number
    open_maintenance: number
  }[]
  meta: {
    current_page: number
    last_page: number
    total: number
    per_page: number
  }
}
