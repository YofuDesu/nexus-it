import type { User, Role } from '../services/authService'
import type { TicketRow } from '../services/tickets'

export const ticketLabels: Record<Role, string> = {
  requester: 'My tickets',
  technician: 'Assigned tickets',
  administrator: 'All tickets',
}

export function visibleTo(user: User, ticket: TicketRow) {
  switch (user.role) {
    case 'administrator':
      return true
    case 'technician':
      return ticket.technician?.id === user.id
    case 'requester':
      return ticket.requester.id === user.id
    default:
      return false
  }
}
