import { Link } from 'react-router'
import type { InboxItem } from '../../services/notifications'
import Icon from '../layout/Icon'

const events = {
  account_pending: ['Account approval', 'approve', 'bg-indigo-400/10 text-indigo-300'],
  ticket_created: ['New ticket', 'ticket', 'bg-sky-400/10 text-sky-300'],
  ticket_assigned: ['Assignment', 'user', 'bg-violet-400/10 text-violet-300'],
  priority_changed: ['Priority', 'ticket', 'bg-amber-400/10 text-amber-300'],
  status_changed: ['Status', 'refresh', 'bg-emerald-400/10 text-emerald-300'],
  public_comment: ['Comment', 'message', 'bg-blue-400/10 text-blue-300'],
  internal_note: ['Internal note', 'lock', 'bg-orange-400/10 text-orange-300'],
} as const

interface Props {
  item: InboxItem
  busy: boolean
  onRead: () => void
  onOpen?: () => void
}

export default function NotificationItem({
  item,
  busy,
  onRead,
  onOpen,
}: Props) {
  const [label, icon, color] = Object.hasOwn(events, item.event)
    ? events[item.event as keyof typeof events]
    : events.ticket_created
  const unread = !item.read_at
  const date = new Date(item.created_at)
  return (
    <li
      className={
        'flex items-center gap-3 px-3 py-4 sm:px-5 hover:bg-slate-800/70 ' +
        (unread ? 'bg-blue-500/5' : '')
      }
    >
      <span
        className={
          'hidden size-10 shrink-0 place-items-center rounded-xl sm:grid ' +
          color
        }
      >
        <Icon name={icon} />
      </span>
      <Link
        className="min-w-0 flex-1 rounded-lg"
        to={item.event === 'account_pending'
          ? '/account-approvals?applicant=' + item.applicant_id
          : '/tickets/' + item.ticket_id}
        onClick={(e) => {
          if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return
          if (unread) onRead()
          onOpen?.()
        }}
      >
        <span className="flex items-center gap-2 text-xs text-slate-400">
          {unread && (
            <span className="size-2 rounded-full bg-blue-400">
              <span className="sr-only">Unread</span>
            </span>
          )}
          {label}
        </span>
        <span
          className={
            'my-1 block text-sm wrap-anywhere ' +
            (unread ? 'font-semibold text-white' : 'text-slate-300')
          }
        >
          {item.message}
        </span>
        <time
          className="block text-xs text-slate-400"
          dateTime={item.created_at}
          title={date.toLocaleString()}
        >
          {date.toLocaleString(undefined, {
            dateStyle: 'medium',
            timeStyle: 'short',
          })}
        </time>
      </Link>
      {unread && (
        <button
          className="rounded-lg p-2.5 text-blue-300 hover:bg-blue-400/15 disabled:opacity-50"
          disabled={busy}
          title="Mark as read"
          aria-label={'Mark as read: ' + item.message}
          onClick={onRead}
        >
          <Icon name="check" />
        </button>
      )}
    </li>
  )
}
