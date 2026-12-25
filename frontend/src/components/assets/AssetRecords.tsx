import { useState, type ReactNode } from 'react'
import { Link } from 'react-router'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import { usePageFocus } from '../../hooks/usePageFocus'
import type { Role } from '../../services/authService'
import type { Work } from '../../services/equipment'
import type {
  Activity,
  Assignment,
  Transfer,
  RelatedTicket,
  RecordsPage,
} from '../../services/assetHistory'
import StatusBadge from '../tickets/StatusBadge'
import RecordPages from './RecordPages'
import { Feedback } from './AssetUI'

const sections = {
  activities: 'Activity',
  tickets: 'Related tickets',
  assignments: 'Assignments',
  transfers: 'Transfers',
  maintenance: 'Maintenance',
}
type Section = keyof typeof sections
function When({ value }: { value: string }) {
  return (
    <time dateTime={value} className="text-xs text-slate-400">
      {new Date(value).toLocaleString()}
    </time>
  )
}
function describe(value: unknown): string {
  if (value == null) return 'None'
  if (Array.isArray(value)) return value.map(describe).join(', ')
  if (typeof value === 'object') {
    if ('before' in value && 'after' in value)
      return describe(value.before) + ' → ' + describe(value.after)
    return 'Changed'
  }
  return String(value).replaceAll('_', ' ')
}
function EventRow({ row, admin }: { row: Activity; admin: boolean }) {
  return (
    <article className="relative ml-2 border-l border-slate-700 pb-6 pl-6">
      <span
        aria-hidden="true"
        className="absolute top-1 -left-1.5 size-3 rounded-full bg-blue-400 ring-4 ring-slate-900"
      />
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h3 className="font-semibold">{row.label}</h3>
        <When value={row.created_at} />
      </div>
      {admin && row.actor && (
        <p className="mt-1 text-slate-400">
          {row.actor.name} · #{row.actor.id}
        </p>
      )}
      {admin && row.changes && (
        <dl className="mt-2 flex flex-wrap gap-2">
          {Object.entries(row.changes).map(([key, value]) => (
            <div
              key={key}
              className="flex flex-wrap gap-2 rounded-md bg-slate-950/70 px-2 py-1 text-xs"
            >
              <dt className="capitalize text-slate-400">
                {key.replaceAll('_', ' ').replace(/ id$/, '')}
              </dt>
              <dd>
                {key === 'ticket_id' && typeof value === 'number' ? (
                  <Link
                    to={'/tickets/' + value}
                    className="text-blue-300 hover:underline"
                  >
                    #{value}
                  </Link>
                ) : (
                  (key.endsWith('_id') ? '#' : '') + describe(value)
                )}
              </dd>
            </div>
          ))}
        </dl>
      )}
    </article>
  )
}
function LoanRow({ row }: { row: Assignment }) {
  return (
    <article className="space-y-2 pb-4">
      <h3 className="font-semibold">
        {row.custodian.name} · #{row.custodian.id}
      </h3>
      <p>
        Issued by {row.issuer.name} · {row.condition_out} ·{' '}
        <When value={row.assigned_at} />
      </p>
      {row.due_on && <p>Due {row.due_on}</p>}
      {row.returned_at ? (
        <p>
          Received by {row.receiver?.name ?? 'Unknown'} · {row.condition_in} ·{' '}
          <When value={row.returned_at} />
        </p>
      ) : (
        <p className="text-emerald-300">Current assignment</p>
      )}
    </article>
  )
}
function MoveRow({ row }: { row: Transfer }) {
  return (
    <article className="space-y-2 pb-4">
      <h3 className="font-semibold">
        {row.from.name} ({row.from.code}) → {row.to.name} ({row.to.code})
      </h3>
      <p className="whitespace-pre-wrap">{row.reason}</p>
      <p className="text-slate-400">
        {row.actor.name} · <When value={row.transferred_at} />
      </p>
    </article>
  )
}
function WorkRow({ row, admin }: { row: Work; admin: boolean }) {
  return (
    <article className="space-y-2 pb-4">
      <h3 className="font-semibold capitalize">
        {row.kind} #{row.id} · {row.outcome || 'Open'}
      </h3>
      <p>
        {row.technician.name} · <When value={row.started_at} />
      </p>
      <p className="whitespace-pre-wrap">{row.issue}</p>
      {row.work_performed && (
        <p className="whitespace-pre-wrap text-slate-300">
          Work performed · {row.work_performed}
        </p>
      )}
      {row.completed_at && (
        <p>
          Completed <When value={row.completed_at} />
        </p>
      )}
      {admin && row.cost != null && <p>Cost · PHP {row.cost}</p>}
      {admin && row.ticket_id && (
        <Link
          className="block text-blue-300 hover:underline"
          to={'/tickets/' + row.ticket_id}
        >
          Ticket #{row.ticket_id}
        </Link>
      )}
    </article>
  )
}
function TicketRow({ row }: { row: RelatedTicket }) {
  return (
    <article className="flex flex-wrap items-center gap-3 pb-4">
      <Link
        className="mr-auto min-w-0 text-blue-300 hover:underline"
        to={'/tickets/' + row.id}
      >
        #{row.id} · {row.subject}
      </Link>
      <span className="capitalize">{row.priority} priority</span>
      <StatusBadge status={row.status} />
    </article>
  )
}
function Records<T extends { id: number }>({
  url,
  label,
  render,
}: {
  url: string
  label: string
  render: (row: T) => ReactNode
}) {
  const [page, setPage] = useState(1)
  const { data, error, retry } = useApiData<RecordsPage<T>>(
    url + (url.includes('?') ? '&' : '?') + 'per_page=10&page=' + page,
  )
  const { target, requestFocus } = usePageFocus(!!data)
  return (
    <div
      ref={target}
      tabIndex={-1}
      className="scroll-mt-24 focus-visible:outline-blue-400"
    >
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <span role="status" className="text-slate-400">
          {data ? label + ' · ' + data.meta.total : ''}
        </span>
        {data && (
          <button type="button" className="p-2 text-blue-300" onClick={retry}>
            Refresh records
          </button>
        )}
      </div>
      {!data ? (
        <Feedback error={error} retry={retry} />
      ) : (
        <>
          {!data.data.length && (
            <p className="text-slate-400">
              No visible records in this section.
            </p>
          )}
          <ol>
            {data.data.map((row) => (
              <li
                key={row.id}
                className={
                  label === 'Activity' ? '' : 'mb-4 border-b border-slate-800'
                }
              >
                {render(row)}
              </li>
            ))}
          </ol>
          <RecordPages
            label={label + ' pages'}
            meta={data.meta}
            change={(n) => {
              requestFocus()
              setPage(n)
            }}
          />
        </>
      )}
    </div>
  )
}
export default function AssetRecords({ id, role }: { id: number; role: Role }) {
  const admin = role === 'administrator'
  const [section, setSection] = useState<Section>('activities')
  const visible: Section[] = ['activities', 'tickets']
  if (admin) visible.push('assignments', 'transfers')
  if (role !== 'requester') visible.push('maintenance')
  const base = '/api/assets/' + id + '/'
  function content() {
    switch (section) {
      case 'activities':
        return (
          <Records<Activity>
            url={base + 'activities'}
            label="Activity"
            render={(row) => <EventRow row={row} admin={admin} />}
          />
        )
      case 'tickets':
        return (
          <Records<RelatedTicket>
            url={base + 'tickets'}
            label="Related tickets"
            render={(row) => <TicketRow row={row} />}
          />
        )
      case 'assignments':
        return (
          <Records<Assignment>
            url={base + 'assignments'}
            label="Assignments"
            render={(row) => <LoanRow row={row} />}
          />
        )
      case 'transfers':
        return (
          <Records<Transfer>
            url={base + 'transfers'}
            label="Transfers"
            render={(row) => <MoveRow row={row} />}
          />
        )
      case 'maintenance':
        return (
          <Records<Work>
            url={
              '/api/maintenance?asset_id=' + id + (admin ? '' : '&state=open')
            }
            label={admin ? 'Maintenance' : 'My open work'}
            render={(row) => <WorkRow row={row} admin={admin} />}
          />
        )
    }
  }
  return (
    <section
      aria-label="Asset records"
      className="mt-5 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-sm wrap-anywhere sm:p-6"
    >
      <h2 className="text-lg font-semibold">Asset records</h2>
      <div
        role="group"
        aria-label="Record type"
        className="mt-4 mb-2 flex flex-wrap gap-2 border-b border-slate-800 pb-4"
      >
        {visible.map((key) => (
          <button
            key={key}
            type="button"
            aria-pressed={section === key}
            onClick={() => setSection(key)}
            className={
              'rounded-lg px-3 py-2 font-medium ' +
              (key === section
                ? 'bg-blue-500/15 text-blue-300 ring-1 ring-blue-500/30'
                : 'text-slate-300 hover:bg-slate-800')
            }
          >
            {key === 'maintenance' && !admin ? 'My open work' : sections[key]}
          </button>
        ))}
      </div>
      {section === 'activities' && (
        <p className="mt-4 text-xs text-slate-400">
          Oldest first · Times shown in your local time zone
        </p>
      )}
      <div key={section}>{content()}</div>
    </section>
  )
}
