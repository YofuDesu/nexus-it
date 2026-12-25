import TicketAssets from '../components/tickets/TicketAssets'
import TicketHistory, {
  type HistorySection,
} from '../components/tickets/TicketHistory'
import { visibleTo } from '../config/ticketAccess'
import { useState } from 'react'
import { useAuth } from '../context/AuthContext'
import TicketManagement from '../components/tickets/TicketManagement'
import { Link, useLocation, useParams } from 'react-router'
import StatusBadge from '../components/tickets/StatusBadge'
import { useTicketData } from '../hooks/useTicketData'
import type { TicketDetails } from '../services/tickets'
import Icon from '../components/layout/Icon'

export default function TicketDetailsPage() {
  const { id } = useParams()
  const { user } = useAuth()
  return <TicketView key={`${id}-${user?.id}-${user?.role}`} id={id} />
}

function TicketView({ id }: { id?: string }) {
  const { user } = useAuth()
  const staff = user?.role === 'administrator' || user?.role === 'technician'
  const [busy, setBusy] = useState(false)
  const [linking, setLinking] = useState(false)
  const [posting, setPosting] = useState(false)
  const [section, setSection] = useState<HistorySection>('comments')
  const [drafts, setDrafts] = useState({ comments: '', notes: '' })
  const { state } = useLocation()
  const [notice, setNotice] = useState(
    state?.created ? `Ticket #${id} submitted successfully.` : '',
  )
  const list = typeof state?.list === 'string' ? state.list : ''
  const valid = id && /^[1-9]\d*$/.test(id)
  const { data, error, retry } = useTicketData<{ data: TicketDetails }>(
    valid ? '/api/tickets/' + id : null,
  )
  const ticket = data?.data
  const problem =
    ticket && (!user || !visibleTo(user, ticket))
      ? 'This ticket is no longer available to you.'
      : valid
        ? error
        : 'Invalid ticket number.'
  return (
    <section>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-4 text-sm">
        <Link
          className="text-blue-300 hover:underline"
          to={{ pathname: '/tickets', search: list }}
        >
          ← Back to tickets
        </Link>
        {valid && (
          <button
            disabled={busy || posting || linking}
            onClick={() => {
              setNotice('')
              retry()
            }}
            className="flex gap-2 rounded-lg p-3 hover:bg-slate-800"
          >
            <Icon name="refresh" />
            Refresh
          </button>
        )}
      </div>
      {notice && (
        <p
          role="status"
          className="mb-5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-emerald-300"
        >
          {notice}
        </p>
      )}
      {problem ? (
        <p role="alert" className="rounded-xl bg-rose-500/10 p-5 text-rose-300">
          {problem}
        </p>
      ) : !ticket ? (
        <p role="status">Loading ticket…</p>
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-4 text-sm font-medium text-slate-400">
            <span>Ticket #{ticket.id}</span>
            <StatusBadge status={ticket.status} />
          </div>
          <h1 className="mt-3 mb-7 text-3xl font-semibold tracking-tight wrap-anywhere">
            {ticket.subject}
          </h1>
          <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_21rem]">
            <div className="min-w-0 space-y-6">
              <article className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900 p-6">
                <h2 className="mb-5 border-b border-slate-800 pb-4 text-lg font-semibold">
                  Description
                </h2>
                <p className="leading-7 whitespace-pre-wrap text-slate-300 wrap-anywhere">
                  {ticket.description}
                </p>
              </article>
              {staff && (
                <fieldset disabled={posting || linking} className="min-w-0">
                  <TicketManagement
                    admin={user?.role === 'administrator'}
                    ticket={ticket}
                    onBusy={(saving) => {
                      if (saving) setNotice('')
                      setBusy(saving)
                    }}
                    refresh={retry}
                    onSaved={(message) => {
                      setNotice(message)
                      retry()
                    }}
                  />
                </fieldset>
              )}
              <TicketAssets
                ticket={ticket}
                busy={busy || posting || linking}
                onBusy={setLinking}
              />
              <TicketHistory
                ticket={ticket}
                staff={staff}
                busy={busy || posting || linking}
                onPosting={setPosting}
                section={section}
                onSelect={setSection}
                drafts={drafts}
                onDraft={(channel, value) =>
                  setDrafts((previous) => ({ ...previous, [channel]: value }))
                }
              />
            </div>
            <aside className="rounded-2xl border border-slate-800 bg-slate-900 p-6">
              <h2 className="text-lg font-semibold">Ticket details</h2>
              <dl className="mt-3 divide-y divide-slate-800 text-sm">
                {[
                  ['Category', ticket.category.name],
                  ['Priority', ticket.priority],
                  ['Requester', ticket.requester.name],
                  ['Technician', ticket.technician?.name || 'Unassigned'],
                  ['Opened', new Date(ticket.created_at).toLocaleString()],
                  ['Updated', new Date(ticket.updated_at).toLocaleString()],
                  [
                    'Resolved',
                    ticket.resolved_at &&
                      new Date(ticket.resolved_at).toLocaleString(),
                  ],
                  [
                    'Closed',
                    ticket.closed_at &&
                      new Date(ticket.closed_at).toLocaleString(),
                  ],
                ].map(
                  ([key, value]) =>
                    value && (
                      <div
                        key={key}
                        className="flex justify-between gap-4 py-3"
                      >
                        <dt className="text-slate-400">{key}</dt>
                        <dd
                          className={
                            'text-right wrap-anywhere ' +
                            (key === 'Priority'
                              ? 'capitalize font-semibold'
                              : '')
                          }
                        >
                          {value}
                        </dd>
                      </div>
                    ),
                )}
              </dl>
            </aside>
          </div>
        </>
      )}
    </section>
  )
}
