import { usePageFocus } from '../hooks/usePageFocus'
import { ticketLabels, visibleTo } from '../config/ticketAccess'
import { Link, useSearchParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useTicketData } from '../hooks/useTicketData'
import type { TicketPage } from '../services/tickets'
import TicketFilters from './tickets/TicketFilters'
import StatusBadge from './tickets/StatusBadge'
import Icon from './layout/Icon'

export default function TicketList({ recent = false }: { recent?: boolean }) {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const filters = new URLSearchParams()
  if (!recent) {
    for (const key of ['search', 'priority', 'status', 'category_id']) {
      const value = params.get(key)
      if (value) filters.set(key, value)
    }
  }
  const number = Number(params.get('page'))
  const page =
    !recent && Number.isSafeInteger(number) && number > 0 ? number : 1
  const query = new URLSearchParams(filters)
  query.set('page', String(page))
  query.set('per_page', recent ? '5' : '10')
  const {
    data: result,
    error,
    retry,
  } = useTicketData<TicketPage>('/api/tickets?' + query)
  const { target, requestFocus } = usePageFocus(Boolean(result || error))
  const Heading = recent ? 'h2' : 'h1'
  if (!user) return null
  const title = ticketLabels[user.role]
  const mismatch = result?.data.some((ticket) => !visibleTo(user, ticket))

  function goTo(next: number) {
    const nextPage = new URLSearchParams(filters)
    if (next > 1) nextPage.set('page', String(next))
    requestFocus()
    setParams(nextPage)
  }

  return (
    <section aria-label={recent ? 'Recent tickets' : title}>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <Heading
          className={
            recent
              ? 'text-xl font-semibold'
              : 'text-3xl font-semibold tracking-tight'
          }
        >
          {recent ? 'Recent tickets' : title}
        </Heading>
        <div className="flex flex-wrap items-center gap-3">
          <button
            onClick={retry}
            className="flex items-center gap-2 rounded-lg px-2 py-3 text-sm text-slate-300 hover:bg-slate-800"
          >
            <Icon name="refresh" />
            Refresh
          </button>
          {user.role === 'requester' && (
            <Link
              className="ticket-primary"
              to="/tickets/new"
              state={{ list: recent ? '' : params.toString() }}
            >
              <span aria-hidden="true">＋</span>Create ticket
            </Link>
          )}
        </div>
      </div>
      {!recent && (
        <TicketFilters
          key={filters.toString()}
          filters={filters}
          apply={setParams}
        />
      )}
      <div
        ref={target}
        tabIndex={-1}
        role="region"
        aria-label={recent ? 'Latest requests' : `Ticket results, page ${page}`}
        className="scroll-mt-24 focus-visible:outline-blue-300 divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900"
      >
        {mismatch ? (
          <p role="alert" className="p-6 text-rose-300">
            The server returned tickets outside your access. Refresh and contact
            an administrator if this continues.
          </p>
        ) : error ? (
          <div role="alert" className="p-6 text-rose-300">
            {error}
          </div>
        ) : !result ? (
          <p role="status" className="p-6 text-slate-300">
            Loading tickets…
          </p>
        ) : result.data.length === 0 ? (
          <div className="flex flex-col items-center gap-3 px-4 py-12 text-center">
            <span className="rounded-xl bg-slate-800 p-4 text-blue-300">
              <Icon name="ticket" />
            </span>
            <p className="font-semibold">
              {filters.size ? 'No matching tickets' : 'No tickets to show'}
            </p>
            {filters.size || page > 1 ? (
              <button
                onClick={() => setParams({})}
                className="text-blue-300 underline"
              >
                Show all available tickets
              </button>
            ) : (
              <p className="text-sm text-slate-400">
                New support requests will appear here.
              </p>
            )}
          </div>
        ) : (
          result.data.map((ticket) => (
            <Link
              key={ticket.id}
              to={'/tickets/' + ticket.id}
              state={{ list: recent ? '' : params.toString() }}
              className="flex flex-wrap items-center gap-3 p-5 first:rounded-t-2xl last:rounded-b-2xl hover:bg-slate-800/80"
            >
              <div className="min-w-0 basis-full sm:flex-1">
                <p className="font-medium wrap-anywhere">{ticket.subject}</p>
                <p className="mt-1 text-sm text-slate-400 wrap-anywhere">
                  #{ticket.id} · {ticket.category.name}
                </p>
                <p className="mt-1 text-xs text-slate-400 wrap-anywhere">
                  {ticket.technician?.name || 'Unassigned'} ·{' '}
                  {new Date(ticket.created_at).toLocaleDateString()}
                </p>
              </div>
              <span className="mr-auto text-sm text-slate-300 capitalize sm:mr-4">
                {ticket.priority} priority
              </span>
              <StatusBadge status={ticket.status} />
              <Icon name="arrow" />
            </Link>
          ))
        )}
      </div>
      {!recent && !mismatch && result && (
        <div className="mt-4 flex flex-wrap items-center gap-3 text-sm">
          <p aria-live="polite" className="mr-auto text-slate-300">
            {result.meta.total} total · Page {page} of {result.meta.last_page}
          </p>
          <button
            className="rounded-lg bg-slate-800 px-4 py-3 disabled:opacity-50"
            disabled={page === 1}
            onClick={() => goTo(page - 1)}
          >
            Previous
          </button>
          <button
            className="rounded-lg bg-slate-800 px-4 py-3 disabled:opacity-50"
            disabled={page >= result.meta.last_page}
            onClick={() => goTo(page + 1)}
          >
            Next
          </button>
        </div>
      )}
    </section>
  )
}
