import { ticketLabels } from './ticketAccess'
import type { Role } from '../services/authService'

export const roleLabels: Record<Role, string> = {
  administrator: 'Administrator',
  technician: 'IT Technician',
  requester: 'Requester',
}

export function navigation(role: Role) {
  return [
    { to: '/dashboard', label: 'Dashboard', icon: 'grid' },
    {
      to: '/tickets',
      label: ticketLabels[role],
      icon: 'ticket',
    },
    { to: '/account', label: 'My account', icon: 'user' },
  ] as const
}
