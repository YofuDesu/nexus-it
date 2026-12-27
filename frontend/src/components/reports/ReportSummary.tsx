import { label, type Preview } from '../../services/reports'

const colors = [
  'bg-blue-400',
  'bg-teal-400',
  'bg-violet-400',
  'bg-amber-400',
  'bg-rose-400',
  'bg-sky-300',
]

export default function ReportSummary({ result }: { result: Preview }) {
  const { summary, meta } = result
  const buckets = Object.entries(summary.counts).sort(([a], [b]) =>
    a.localeCompare(b),
  )
  return (
    <section
      aria-label="Matching records"
      className="flex flex-col gap-4 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:flex-row sm:items-center sm:gap-8"
    >
      <div className="shrink-0">
        <p className="text-xs text-slate-400">Matching records</p>
        <p className="mt-1 text-3xl font-bold tabular-nums">
          {meta.total.toLocaleString()}
        </p>
      </div>
      {meta.total > 0 && (
        <div className="min-w-0 flex-1">
          <p className="mb-2 text-xs text-slate-400">By {summary.group_by}</p>
          <div
            aria-hidden="true"
            className="flex h-2 overflow-hidden rounded-full"
          >
            {buckets.map(([name, count], i) => (
              <span
                key={name}
                className={colors[i % colors.length]}
                style={{ width: (100 * count) / meta.total + '%' }}
              />
            ))}
          </div>
          <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-300">
            {buckets.map(([name, count], i) => (
              <li key={name} className="flex items-center gap-2">
                <span
                  className={
                    'h-2 w-2 rounded-full ' + colors[i % colors.length]
                  }
                />
                {label(name)} <strong>{count.toLocaleString()}</strong>
              </li>
            ))}
          </ul>
        </div>
      )}
    </section>
  )
}
