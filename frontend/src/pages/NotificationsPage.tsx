import { useSearchParams } from 'react-router'
import NotificationList, {
  ReadAll,
} from '../components/notifications/NotificationList'
import Icon from '../components/layout/Icon'
import { useNotifications } from '../hooks/useNotifications'

export default function NotificationsPage() {
  const [params, setParams] = useSearchParams()
  const raw = params.get('filter')
  const filter = raw === 'unread' || raw === 'read' ? raw : 'all'
  const current = Number(params.get('page'))
  const page =
    Number.isInteger(current) && current >= 1 && current <= 1000000
      ? current
      : 1
  const inbox = useNotifications(
    new URLSearchParams({
      filter,
      page: String(page),
      per_page: '10',
    }).toString(),
  )
  const meta = inbox.page?.meta
  function go(n: number) {
    setParams({ filter, page: String(n) })
    document.getElementById('content')?.focus()
    window.scrollTo(0, 0)
  }
  const empty =
    page > 1
      ? 'No more notifications on this page.'
      : filter === 'unread'
        ? 'You’re all caught up.'
        : filter === 'read'
          ? 'No read notifications yet.'
          : 'Ticket updates will appear here.'
  return (
    <div className="mx-auto max-w-4xl space-y-5">
      <header className="welcome flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-blue-400/20 p-5 sm:p-8">
        <div>
          <div className="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-blue-200">
            <Icon name="bell" />
            Ticket updates
          </div>
          <h1 className="text-3xl font-bold tracking-tight">Notifications</h1>
          <p role="status" className="mt-2 text-sm text-slate-300">
            {meta
              ? meta.unread_count + ' unread across your inbox'
              : inbox.error
                ? 'Inbox unavailable'
                : 'Checking your inbox…'}
          </p>
        </div>
        <button
          onClick={inbox.retry}
          className="flex items-center gap-2 rounded-xl border border-blue-200/30 px-4 py-2.5 text-sm hover:bg-white/10"
        >
          <Icon name="refresh" />
          Refresh
        </button>
      </header>
      <section
        aria-label="Notification history"
        className="rounded-2xl border border-slate-800 bg-slate-900"
      >
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 p-3">
          <div role="group" aria-label="Read status" className="flex gap-1">
            {['all', 'unread', 'read'].map((value) => (
              <button
                key={value}
                aria-pressed={filter === value}
                className={
                  'rounded-lg px-3 py-2 text-sm font-medium capitalize ' +
                  (filter === value
                    ? 'bg-blue-600 text-white'
                    : 'text-slate-300 hover:bg-slate-800')
                }
                onClick={() => setParams({ filter: value })}
              >
                {value}
              </button>
            ))}
          </div>
          <ReadAll inbox={inbox} />
        </div>
        <NotificationList inbox={inbox} empty={empty} />
        {meta && (meta.last_page > 1 || page > 1) && (
          <nav
            aria-label="Notification pages"
            className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 p-3 text-sm"
          >
            <button
              className="rounded-lg border border-slate-700 px-3 py-2 disabled:opacity-40"
              disabled={page === 1}
              onClick={() => go(Math.min(page - 1, meta.last_page))}
            >
              Previous
            </button>
            <span className="text-slate-400">
              {page > meta.last_page
                ? 'End of list'
                : page + ' / ' + meta.last_page}
            </span>
            <button
              className="rounded-lg border border-slate-700 px-3 py-2 disabled:opacity-40"
              disabled={page >= meta.last_page}
              onClick={() => go(page + 1)}
            >
              Next
            </button>
          </nav>
        )}
      </section>
    </div>
  )
}
