import { Link } from 'react-router'
import Icon from '../layout/Icon'
import { label, type Row, type Report } from '../../services/reports'

const columns = {
  activity: ['Event', 'Actor', 'Subject', 'Occurred'],
  tickets: ['Ticket', 'Priority', 'Status', 'Created'],
  assets: ['Asset', 'Condition', 'Status', 'Registered'],
  maintenance: ['Maintenance', 'Technician', 'Outcome', 'Started'],
}

function timestamp(value: Row[string]) {
  return value ? String(value).slice(0, 19) : '—'
}

function reference(type: string, id: Row[string]) {
  if (!id) return '—'
  const path =
    type === 'ticket'
      ? '/tickets/'
      : type === 'asset'
        ? '/assets/'
        : type === 'article'
          ? '/knowledge-base/'
          : null
  const title = label(type) + ' #' + id
  return path ? (
    <Link to={path + id} className="text-blue-300 hover:underline">
      {title}
    </Link>
  ) : (
    title
  )
}

function cells(report: Report, row: Row) {
  switch (report) {
    case 'activity':
      return [
        label(String(row.event)),
        row.actor_id
          ? (row.actor_name || 'User') + ' · #' + row.actor_id
          : 'Anonymous',
        reference(String(row.module), row.subject_id),
        timestamp(row.occurred_at),
      ]
    case 'tickets':
      return [
        row.subject,
        label(String(row.priority)),
        label(String(row.status)),
        timestamp(row.created_at),
      ]
    case 'assets':
      return [
        row.name,
        label(String(row.condition)),
        label(String(row.status)),
        timestamp(row.created_at),
      ]
    case 'maintenance':
      return [
        label(String(row.kind)),
        'User #' + row.technician_id,
        row.outcome ? label(String(row.outcome)) : 'Open',
        timestamp(row.started_at),
      ]
  }
}

function subtitle(report: Report, row: Row) {
  if (report === 'activity') return label(String(row.module))
  if (report === 'tickets') return reference('ticket', row.id)
  if (report === 'assets')
    return (
      <Link className="text-blue-300 hover:underline" to={'/assets/' + row.id}>
        {row.asset_tag}
      </Link>
    )
  return reference('asset', row.asset_id)
}

export default function ReportTable({
  report,
  rows,
}: {
  report: Report
  rows: Row[]
}) {
  return (
    <ul className="divide-y divide-slate-800">
      {rows.map((row) => {
        const values = cells(report, row)
        return (
          <li
            key={String(row.source ?? report) + '-' + row.id}
            className="p-4 sm:px-5"
          >
            <div className="grid gap-3 xl:grid-cols-[1.5fr_1fr_1fr_10rem] xl:items-center">
              <div className="flex min-w-0 items-start gap-3">
                <span className="rounded-xl bg-blue-500/10 p-2.5 text-blue-300">
                  <Icon
                    name={
                      report === 'activity'
                        ? 'history'
                        : report === 'tickets'
                          ? 'ticket'
                          : report === 'assets'
                            ? 'asset'
                            : 'tools'
                    }
                  />
                </span>
                <div className="min-w-0 [overflow-wrap:anywhere]">
                  <div className="font-semibold text-slate-100">
                    {values[0]}
                  </div>
                  <div className="mt-1 text-xs text-slate-400">
                    {subtitle(report, row)}
                  </div>
                </div>
              </div>
              {values.slice(1).map((value, i) => (
                <div
                  key={columns[report][i + 1]}
                  className="flex min-w-0 flex-wrap justify-between gap-1 text-xs text-slate-300 [overflow-wrap:anywhere] xl:block"
                >
                  <span className="text-slate-400 xl:mb-1 xl:block">
                    {columns[report][i + 1]}
                  </span>
                  <span className="min-w-0">{value}</span>
                </div>
              ))}
            </div>
            <details className="mt-2 text-xs">
              <summary className="w-fit cursor-pointer py-1 text-slate-400 hover:text-white">
                Record details
              </summary>
              <dl className="mt-2 grid gap-3 rounded-lg bg-slate-950/60 p-4 sm:grid-cols-2 xl:grid-cols-4">
                {Object.entries(row).map(([key, value]) => (
                  <div key={key} className="min-w-0">
                    <dt className="text-slate-400">{label(key)}</dt>
                    <dd className="mt-1 [overflow-wrap:anywhere]">
                      {value ?? '—'}
                    </dd>
                  </div>
                ))}
              </dl>
            </details>
          </li>
        )
      })}
    </ul>
  )
}
