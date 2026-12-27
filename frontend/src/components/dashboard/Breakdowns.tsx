import { Link } from 'react-router'
import { statuses, priorities } from '../../services/tickets'
import { statuses as inventory } from '../../services/assets'
import type { Overview } from '../../services/dashboard'
import Panel from './Panel'

const colors = ['#60a5fa', '#a78bfa', '#fbbf24', '#34d399', '#64748b']
const priorityColors = ['#94a3b8', '#60a5fa', '#fb923c', '#fb7185']
const assetColors = ['#34d399', '#60a5fa', '#a78bfa', '#fbbf24', '#64748b']

export function TicketStatus({ tickets }: { tickets: Overview['tickets'] }) {
  const slices = statuses.map((key, i) => {
    const start = statuses
      .slice(0, i)
      .reduce((a, s) => a + tickets.statuses[s], 0)
    return (
      colors[i] +
      ' ' +
      (100 * start) / (tickets.total || 1) +
      '% ' +
      (100 * (start + tickets.statuses[key])) / (tickets.total || 1) +
      '%'
    )
  })
  return (
    <Panel title="Ticket status">
      <div
        className="mx-auto my-5 grid size-40 place-items-center rounded-full"
        style={{
          background: tickets.total
            ? 'conic-gradient(' + slices.join(',') + ')'
            : '#243147',
        }}
      >
        <Link
          to="/tickets"
          className="grid size-32 place-content-center rounded-full bg-slate-900 text-center hover:bg-slate-800"
        >
          <strong className="text-3xl">{tickets.total}</strong>
          <span className="text-xs text-slate-400">Total tickets</span>
        </Link>
      </div>
      {statuses.map((key, i) => (
        <Link
          className="flex items-center gap-3 rounded-lg px-2 py-1.5 text-sm capitalize hover:bg-slate-800"
          key={key}
          to={'/tickets?status=' + key}
        >
          <span
            className="size-2.5 rounded-full"
            style={{ background: colors[i] }}
          />
          {key.replaceAll('_', ' ')}
          <strong className="ml-auto">{tickets.statuses[key]}</strong>
        </Link>
      ))}
    </Panel>
  )
}

function Bars({
  rows,
  total,
}: {
  rows: { label: string; value: number; to: string; color: string }[]
  total: number
}) {
  return (
    <div className="grid gap-3">
      {rows.map((r) => (
        <Link key={r.to} to={r.to} className="group rounded-md py-0.5">
          <div className="mb-2 flex justify-between gap-2 text-sm">
            <span className="capitalize text-slate-300 wrap-anywhere group-hover:text-white">
              {r.label}
            </span>
            <strong>{r.value}</strong>
          </div>
          <div className="h-1.5 overflow-hidden rounded-full bg-slate-800">
            <div
              className="h-full rounded-full"
              style={{
                background: r.color,
                width: (100 * r.value) / (total || 1) + '%',
              }}
            />
          </div>
        </Link>
      ))}
    </div>
  )
}
export function Breakdowns({ summary }: { summary: Overview }) {
  const { tickets, assets } = summary
  return (
    <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
      <Panel title="Ticket priority">
        <Bars
          total={tickets.total}
          rows={priorities
            .map((key, i) => ({
              label: key,
              value: tickets.priorities[key],
              to: '/tickets?priority=' + key,
              color: priorityColors[i],
            }))
            .reverse()}
        />
      </Panel>
      <Panel
        title="Equipment"
        action={
          <Link className="text-sm text-blue-300" to="/assets">
            {assets.total} total →
          </Link>
        }
      >
        <Bars
          total={assets.total}
          rows={inventory.map((key, i) => ({
            label: key,
            value: assets.statuses[key],
            to: '/assets?status=' + key,
            color: assetColors[i],
          }))}
        />
      </Panel>
      <Panel title="Top categories">
        {tickets.top_categories.length ? (
          <Bars
            total={tickets.total}
            rows={tickets.top_categories
              .slice(0, 5)
              .map((c) => ({
                label: c.name,
                value: c.total,
                to: '/tickets?category_id=' + c.id,
                color: '#60a5fa',
              }))}
          />
        ) : (
          <p className="text-sm text-slate-400">No tickets yet.</p>
        )}
      </Panel>
    </div>
  )
}
