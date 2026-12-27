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
    {
      to: '/assets',
      label: role === 'requester' ? 'My equipment' : 'Asset inventory',
      icon: 'asset',
    },
    ...(role === 'requester' ? [] : [
      { to: '/maintenance', label: 'Maintenance', icon: 'tools' } as const,
    ]),
    { to: '/knowledge-base', label: 'Knowledge base', icon: 'book' },
    ...(role === 'administrator' ? [
      { to: '/account-approvals', label: 'Account approvals', icon: 'approve' } as const,
      { to: '/activity-logs', label: 'Activity logs', icon: 'history' } as const,
      { to: '/reports', label: 'Reports', icon: 'reports' } as const,
    ] : []),
    { to: '/notifications', label: 'Notifications', icon: 'bell' },
    { to: '/account', label: 'My account', icon: 'user' },
  ] as const
}
