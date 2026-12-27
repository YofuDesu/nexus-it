import type { useNotifications } from '../../hooks/useNotifications'
import NotificationItem from './NotificationItem'

type Inbox = ReturnType<typeof useNotifications>

export function ReadAll({ inbox }: { inbox: Inbox }) {
  return (
    <button
      className="rounded-lg px-2 py-2 text-sm font-medium text-blue-300 hover:bg-blue-400/10 disabled:opacity-50"
      disabled={!inbox.count || inbox.pending !== undefined}
      onClick={() => void inbox.read('all')}
    >
      {inbox.pending === 'all' ? 'Updating…' : 'Mark all as read'}
    </button>
  )
}

export default function NotificationList({
  inbox,
  onOpen,
  empty,
}: {
  inbox: Inbox
  onOpen?: () => void
  empty: string
}) {
  const { page, error, pending, retry, read } = inbox
  if (!page && !error)
    return (
      <p role="status" className="p-6 text-sm text-slate-400">
        Loading notifications…
      </p>
    )
  return (
    <>
      {error && (
        <div role="alert" className="p-4 text-sm text-rose-300">
          {error}{' '}
          <button className="p-2 underline" onClick={retry}>
            Retry
          </button>
        </div>
      )}
      {page &&
        (page.data.length ? (
          <ul
            className="divide-y divide-slate-800"
            aria-busy={pending !== undefined}
          >
            {page.data.map((item) => (
              <NotificationItem
                key={item.id}
                item={item}
                busy={pending !== undefined}
                onOpen={onOpen}
                onRead={() => void read(item.id)}
              />
            ))}
          </ul>
        ) : (
          <p
            role="status"
            className="px-4 py-10 text-center text-sm text-slate-400"
          >
            {empty}
          </p>
        ))}
    </>
  )
}
