import { useEffect, useState } from 'react'
import { useAuth } from '../context/AuthContext'
import Icon from './layout/Icon'

interface TicketRow {
  id: number
  subject: string
  priority: string
  status: string
  category: { name: string }
  technician: { name: string } | null
  created_at: string
}

interface TicketPage {
  data: TicketRow[]
  meta: { total: number; last_page: number }
}

const statusStyles: Record<string, string> = {
  open: 'bg-blue-400/10 text-blue-300',
  pending: 'bg-amber-400/10 text-amber-300',
  in_progress: 'bg-violet-400/10 text-violet-300',
  resolved: 'bg-emerald-400/10 text-emerald-300',
  closed: 'bg-slate-700 text-slate-200',
}

export default function TicketList({ recent = false }: { recent?: boolean }) {
  const { user } = useAuth()
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState<TicketPage | null>(null)
  const [error, setError] = useState('')
  const limit = recent ? 5 : 10
  const Heading = recent ? 'h2' : 'h1'
  const title = user?.role === 'requester' ? 'My tickets' : 'All tickets'

  function load(nextPage: number) {
    setResult(null)
    setError('')
    setPage(nextPage)
    setRevision((value) => value + 1)
  }

  useEffect(() => {
    const controller = new AbortController()
    const { signal } = controller
    async function fetchPage() {
      try {
        const response = await fetch(
          `/api/tickets?page=${page}&per_page=${limit}`,
          {
            signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
          },
        )
        if (signal.aborted) return
        if (response.status === 401) {
          setError('Your session expired. Reload the page to sign in again.')
          return
        }
        if (!response.ok) throw new Error()
        const body: TicketPage = await response.json()
        if (!Array.isArray(body.data) || !body.meta) throw new Error()
        if (!signal.aborted) setResult(body)
      } catch {
        if (!signal.aborted)
          setError(
            'Unable to load tickets. Check your connection and try again.',
          )
      }
    }
    void fetchPage()
    return () => controller.abort()
  }, [limit, page, revision])

  return (
    <section aria-label={recent ? 'Recent tickets' : title}>
      <div className="mb-4 flex items-center justify-between gap-2">
        <Heading
          className={
            recent
              ? 'text-xl font-semibold'
              : 'text-3xl font-semibold tracking-tight'
          }
        >
          {recent ? 'Recent tickets' : title}
        </Heading>
        <button
          className="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm text-slate-300 hover:bg-slate-800"
          onClick={() => load(page)}
        >
          <Icon name="refresh" />
          Refresh
        </button>
      </div>
      <div className="divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900">
        {error ? (
          <p role="alert" className="p-6 text-rose-300">
            {error}
          </p>
        ) : !result ? (
          <p role="status" className="p-6 text-slate-300">
            Loading tickets…
          </p>
        ) : result.data.length === 0 ? (
          <div className="flex flex-col items-center gap-3 px-4 py-14 text-center">
            <span className="rounded-xl bg-slate-800 p-4 text-blue-300">
              <Icon name="ticket" />
            </span>
            <p className="font-semibold">No tickets to show</p>
            <p className="text-sm text-slate-400">
              New support requests will appear here.
            </p>
          </div>
        ) : (
          result.data.map((ticket) => (
            <details key={ticket.id} className="px-5">
              <summary className="group flex flex-wrap items-center gap-3 py-5">
                <div className="min-w-0 basis-full sm:flex-1">
                  <p className="font-medium wrap-anywhere">{ticket.subject}</p>
                  <p className="mt-1 text-sm text-slate-400 wrap-anywhere">
                    #{ticket.id} · {ticket.category.name}
                  </p>
                </div>
                <span className="mr-auto text-sm text-slate-300 capitalize sm:mr-4">
                  {ticket.priority} priority
                </span>
                <span
                  className={`rounded-full px-3 py-1 text-xs font-semibold capitalize ${statusStyles[ticket.status] || 'bg-slate-800'}`}
                >
                  {ticket.status.replaceAll('_', ' ')}
                </span>
                <span className="group-open:rotate-180">
                  <Icon name="down" />
                </span>
              </summary>
              <div className="flex flex-wrap justify-between gap-2 pb-5 text-sm text-slate-300 wrap-anywhere">
                <span>
                  {ticket.technician
                    ? 'Assigned to ' + ticket.technician.name
                    : 'Unassigned'}
                </span>
                <span>
                  Opened {new Date(ticket.created_at).toLocaleString()}
                </span>
              </div>
            </details>
          ))
        )}
      </div>
      {!recent && result && (
        <div className="mt-4 flex flex-wrap items-center gap-3 text-sm">
          <p aria-live="polite" className="mr-auto text-slate-300">
            {result.meta.total} total · Page {page}
          </p>
          <button
            className="rounded-lg bg-slate-800 px-4 py-3 disabled:opacity-50"
            disabled={page === 1}
            onClick={() => load(page - 1)}
          >
            Previous
          </button>
          <button
            className="rounded-lg bg-slate-800 px-4 py-3 disabled:opacity-50"
            disabled={page >= result.meta.last_page}
            onClick={() => load(page + 1)}
          >
            Next
          </button>
        </div>
      )}
    </section>
  )
}
