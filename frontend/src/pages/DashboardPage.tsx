import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import type { Role } from '../services/authService'
import type { Overview } from '../services/dashboard'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import TicketTrends from '../components/dashboard/TicketTrends'
import TeamWorkload from '../components/dashboard/TeamWorkload'
import Panel, { Feedback } from '../components/dashboard/Panel'
import { Breakdowns, TicketStatus } from '../components/dashboard/Breakdowns'
import StatusBadge from '../components/tickets/StatusBadge'
import Icon from '../components/layout/Icon'

const headings = {
  administrator: 'Service desk overview',
  technician: 'My work queue',
  requester: 'My support overview',
}

function Metrics({ summary: s, role }: { summary: Overview; role: Role }) {
  const t = s.tickets
  const cards = [
    {
      label: 'Active tickets',
      value: t.active,
      note: t.urgent_active + ' urgent',
      icon: 'ticket',
      to: '/tickets',
      color: 'bg-blue-500/15 text-blue-300',
    },
    {
      label: 'Resolved',
      value: t.statuses.resolved,
      note: 'Awaiting closure',
      icon: 'check',
      to: '/tickets?status=resolved',
      color: 'bg-emerald-500/15 text-emerald-300',
    },
    role === 'requester'
      ? {
          label: 'My equipment',
          value: s.assets.total,
          note: 'Assigned to me',
          icon: 'asset' as const,
          to: '/assets',
          color: 'bg-amber-500/15 text-amber-300',
        }
      : {
          label: 'Maintenance',
          value: s.open_maintenance,
          note: role === 'administrator' ? 'Open jobs' : 'Assigned jobs',
          icon: 'tools' as const,
          to: '/maintenance',
          color: 'bg-amber-500/15 text-amber-300',
        },
    {
      label: 'Unread',
      value: s.unread_notifications,
      note: 'Notifications',
      icon: 'bell',
      to: '/notifications?filter=unread',
      color: 'bg-violet-500/15 text-violet-300',
    },
  ] as const
  return (
    <div className="grid grid-cols-2 gap-3 xl:grid-cols-4 sm:gap-5">
      {cards.map((c) => (
        <Link
          key={c.label}
          to={c.to}
          className="group relative min-w-0 rounded-2xl border border-slate-800 bg-slate-900/80 p-4 transition-colors hover:border-blue-500/60 sm:p-5"
        >
          <span
            className={
              'mb-2 grid size-9 place-items-center rounded-xl sm:absolute sm:top-5 sm:right-5 ' +
              c.color
            }
          >
            <Icon name={c.icon} />
          </span>
          <p className="text-sm font-medium text-slate-300 sm:pr-10">
            {c.label}
          </p>
          <p className="my-1 text-3xl font-semibold tracking-tight wrap-anywhere">
            {c.value ?? '—'}
          </p>
          <p className="text-xs text-slate-400">{c.note}</p>
        </Link>
      ))}
    </div>
  )
}
function Recent({ summary }: { summary: Overview }) {
  return (
    <Panel
      title="Recently updated tickets"
      action={
        <Link to="/tickets" className="text-sm text-blue-300">
          View all →
        </Link>
      }
    >
      {summary.recent_tickets.length === 0 ? (
        <p className="text-sm text-slate-400">No tickets to show.</p>
      ) : (
        <table className="w-full table-fixed text-left text-sm">
          <thead className="text-xs text-slate-400">
            <tr>
              <th className="pb-3">Ticket</th>
              <th className="hidden w-24 pb-3 md:table-cell">Priority</th>
              <th className="w-28 pb-3 sm:w-36">Status</th>
              <th className="hidden w-36 pb-3 text-right md:table-cell">
                Updated
              </th>
            </tr>
          </thead>
          <tbody>
            {summary.recent_tickets.map((t) => (
              <tr key={t.id} className="border-t border-slate-800">
                <td className="py-4 pr-3">
                  <Link
                    className="font-medium wrap-anywhere hover:text-blue-300"
                    to={'/tickets/' + t.id}
                  >
                    <span className="mr-2 text-slate-400">#{t.id}</span>
                    {t.subject}
                  </Link>
                  <span className="mt-1 block text-xs text-slate-400 capitalize md:hidden">
                    {t.priority} priority
                  </span>
                </td>
                <td className="hidden capitalize md:table-cell">
                  {t.priority}
                </td>
                <td>
                  <StatusBadge status={t.status} />
                </td>
                <td className="hidden text-right text-xs text-slate-400 md:table-cell">
                  {t.updated_at
                    ? new Date(t.updated_at).toLocaleString(undefined, {
                        month: 'short',
                        day: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit',
                      })
                    : '—'}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Panel>
  )
}
function OverviewPanels({
  role,
  days,
  choose,
}: {
  role: Role
  days: number
  choose: (d: number) => void
}) {
  const { data, error, retry } = useApiData<{ data: Overview }>(
    '/api/dashboard/summary',
  )
  const summary = data?.data
  return (
    <>
      {role === 'administrator' && Boolean(summary?.pending_approvals) && (
        <Link
          to="/account-approvals"
          className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-800 bg-blue-950/40 px-5 py-4 text-sm text-blue-100 hover:border-blue-500"
        >
          <span>Accounts awaiting approval ({summary?.pending_approvals})</span>
          <span className="font-semibold text-blue-300">Review requests →</span>
        </Link>
      )}
      {summary ? (
        <Metrics summary={summary} role={role} />
      ) : (
        <Feedback error={error} retry={retry} />
      )}
      <div className="grid gap-5 xl:grid-cols-[minmax(0,1.9fr)_minmax(17rem,1fr)]">
        <TicketTrends days={days} choose={choose} />
        {summary && <TicketStatus tickets={summary.tickets} />}
      </div>
      {summary && (
        <>
          <div className="flex flex-wrap justify-between gap-3 px-1 text-sm text-slate-400">
            <span>
              Current snapshot ·{' '}
              {new Date(summary.generated_at).toLocaleString()}
            </span>
            {role === 'administrator' && (
              <Link to="/tickets" className="text-amber-300">
                {summary.tickets.unassigned_active} active tickets unassigned →
              </Link>
            )}
            <Link
              to="/knowledge-base?status=published"
              className="text-blue-300"
            >
              {summary.published_articles} published guides →
            </Link>
          </div>
          <Recent summary={summary} />
          <Breakdowns summary={summary} />
        </>
      )}
      {role === 'administrator' && <TeamWorkload />}
    </>
  )
}
export default function DashboardPage() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const [revision, setRevision] = useState(0)
  if (!user) return null
  const days = Number(params.get('days'))
  const requester = user.role === 'requester'
  return (
    <div className="space-y-5 tabular-nums">
      <header className="flex flex-wrap items-center justify-between gap-4 pb-1">
        <div>
          <p className="mb-1 text-sm text-slate-400 wrap-anywhere">
            Welcome, {user.name.trim().split(/\s+/)[0]}
          </p>
          <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
            {headings[user.role]}
          </h1>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => setRevision((r) => r + 1)}
            className="flex items-center gap-2 rounded-xl border border-slate-700 px-3 py-2.5 text-sm hover:bg-slate-800"
          >
            <Icon name="refresh" />
            Refresh
          </button>
          <Link
            to={requester ? '/tickets/new' : '/tickets'}
            className="flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-medium hover:bg-blue-500"
          >
            {requester ? 'Create ticket' : 'View tickets'}
            <Icon name="arrow" />
          </Link>
        </div>
      </header>
      <OverviewPanels
        key={user.id + ':' + user.role + ':' + revision}
        role={user.role}
        days={[7, 30, 90].includes(days) ? days : 30}
        choose={(n) => setParams({ days: String(n) })}
      />
    </div>
  )
}
