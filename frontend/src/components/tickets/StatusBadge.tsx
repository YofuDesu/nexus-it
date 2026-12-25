import type { TicketRow } from '../../services/tickets'

const styles = {
  open: 'bg-blue-400/10 text-blue-300',
  pending: 'bg-amber-400/10 text-amber-300',
  in_progress: 'bg-violet-400/10 text-violet-300',
  resolved: 'bg-emerald-400/10 text-emerald-300',
  closed: 'bg-slate-700 text-slate-200',
}

export default function StatusBadge({ status }: Pick<TicketRow, 'status'>) {
  return (
    <span
      className={`inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold capitalize ${styles[status]}`}
    >
      <span className="size-1.5 rounded-full bg-current" />
      {status.replaceAll('_', ' ')}
    </span>
  )
}
