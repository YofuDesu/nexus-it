import { useState } from 'react'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import type { Trends } from '../../services/dashboard'
import Panel, { Feedback } from './Panel'

const lines = [
  { key: 'created', color: '#60a5fa', label: 'Created' },
  { key: 'resolved', color: '#34d399', label: 'Resolved' },
  { key: 'closed', color: '#c4b5fd', label: 'Closed' },
] as const

// API dates are calendar days in the reporting timezone, not local instants.
function label(date: string) {
  return new Date(date + 'T00:00:00Z').toLocaleDateString(undefined, {
    month: 'short',
    day: 'numeric',
    timeZone: 'UTC',
  })
}
function duration(minutes: number | null) {
  if (minutes === null) return '—'
  const n = Math.round(minutes)
  if (n < 60) return minutes > 0 && n === 0 ? '<1 min' : n + ' min'
  return Math.floor(n / 60) + 'h ' + (n % 60) + 'm'
}

function Plot({ series }: { series: Trends }) {
  const { daily, totals } = series
  const [index, setIndex] = useState(daily.length - 1)
  const [hidden, setHidden] = useState<string[]>([])
  const visible = lines.filter((l) => !hidden.includes(l.key))
  const peak = Math.max(
    1,
    ...daily.flatMap((d) => visible.map((l) => d[l.key])),
  )
  const unit = Math.ceil(peak / 4)
  const x = (i: number) => (1000 * i) / (daily.length - 1)
  const y = (n: number) => 180 - (180 * n) / (4 * unit)
  const point = daily[index]
  const description =
    label(point.date) +
    ' · ' +
    visible.map((l) => l.label + ' ' + point[l.key]).join(' · ')
  return (
    <>
      <div className="flex flex-wrap gap-2">
        {lines.map(({ key, label, color }) => {
          const enabled = !hidden.includes(key)
          return (
            <button
              key={key}
              aria-pressed={enabled}
              title={'Toggle ' + label}
              className={
                'flex items-center gap-2 rounded-lg border px-2 py-1.5 text-xs ' +
                (enabled
                  ? 'border-slate-700 text-slate-200'
                  : 'border-transparent text-slate-500 line-through')
              }
              onClick={() =>
                setHidden(
                  enabled
                    ? visible.length === 1
                      ? []
                      : [...hidden, key]
                    : hidden.filter((h) => h !== key),
                )
              }
            >
              <span
                style={{ backgroundColor: color }}
                className="size-2 rounded-full"
              />
              {label}
              <strong>{totals[key]}</strong>
            </button>
          )
        })}
      </div>
      <div className="mt-7 mb-4 flex gap-3">
        <div className="flex h-44 shrink-0 flex-col justify-between text-right text-xs leading-none text-slate-400">
          {[4, 3, 2, 1, 0].map((n) => (
            <span key={n}>{n * unit}</span>
          ))}
        </div>
        <div className="min-w-0 flex-1">
          <div className="relative h-44 focus-within:ring-2 focus-within:ring-blue-300">
            <svg
              className="h-full w-full overflow-visible"
              viewBox="0 0 1000 180"
              preserveAspectRatio="none"
              aria-hidden="true"
            >
              {[0, 1, 2, 3, 4].map((n) => (
                <line
                  key={n}
                  x1="0"
                  x2="1000"
                  y1={y(n * unit)}
                  y2={y(n * unit)}
                  stroke="#28364d"
                  strokeDasharray={n ? '5 5' : undefined}
                />
              ))}
              {visible.map(({ key, color }) => (
                <polyline
                  key={key}
                  points={daily.map((d, i) => x(i) + ',' + y(d[key])).join(' ')}
                  stroke={color}
                  fill="none"
                  strokeWidth="2.5"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </svg>
            <span
              className="absolute inset-y-0 border-l border-dashed border-slate-400"
              style={{ left: x(index) / 10 + '%' }}
            />
            {visible.map((l) => (
              <span
                key={l.key}
                className="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-slate-900"
                style={{
                  left: x(index) / 10 + '%',
                  top: y(point[l.key]) / 1.8 + '%',
                  backgroundColor: l.color,
                }}
              />
            ))}
            <input
              type="range"
              min={0}
              max={daily.length - 1}
              value={index}
              aria-label="Inspect a day"
              aria-valuetext={description}
              className="absolute inset-0 h-full w-full cursor-crosshair opacity-0"
              onChange={(e) => setIndex(e.target.valueAsNumber)}
              onPointerMove={(e) => {
                if (e.pointerType === 'mouse') {
                  const rect = e.currentTarget.getBoundingClientRect()
                  setIndex(
                    Math.min(
                      daily.length - 1,
                      Math.max(
                        0,
                        Math.round(
                          ((e.clientX - rect.left) / rect.width) *
                            (daily.length - 1),
                        ),
                      ),
                    ),
                  )
                }
              }}
            />
          </div>
          <div className="mt-3 flex justify-between text-[11px] text-slate-400">
            {[0, 1, 2, 3, 4].map((i) => (
              <span key={i} className={i % 2 ? 'hidden sm:inline' : ''}>
                {label(daily[Math.round((i * (daily.length - 1)) / 4)].date)}
              </span>
            ))}
          </div>
        </div>
      </div>
      <p className="text-xs text-slate-300">{description}</p>
      <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 pt-4 text-xs text-slate-400">
        <span>
          Avg. resolution{' '}
          <strong className="ml-1 text-sm text-slate-100">
            {duration(series.average_resolution_minutes)}
          </strong>{' '}
          · {series.resolution_samples} samples
        </span>
        <span>{series.timezone} · Today is partial</span>
      </div>
      <details className="mt-3 text-xs text-slate-400">
        <summary className="w-fit text-blue-300">
          Daily values and definitions
        </summary>
        <p className="my-3">
          Resolution time includes nights and weekends. Reopening a ticket
          clears its previous resolution. Counts reflect current ticket access.
        </p>
        <div className="max-h-56 overflow-auto">
          <table className="w-full text-left">
            <thead>
              <tr>
                <th>Date</th>
                {lines.map((l) => (
                  <th key={l.key}>{l.label}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {daily.map((d) => (
                <tr key={d.date}>
                  <td>{label(d.date)}</td>
                  {lines.map((l) => (
                    <td key={l.key}>{d[l.key]}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </details>
    </>
  )
}

export default function TicketTrends({
  days,
  choose,
}: {
  days: number
  choose: (n: number) => void
}) {
  const { data, error, retry } = useApiData<{ data: Trends }>(
    '/api/dashboard/trends?days=' + days,
  )
  return (
    <Panel
      title="Ticket trends"
      action={
        <div
          role="group"
          aria-label="Trend period"
          className="flex rounded-lg bg-slate-950 p-1"
        >
          {[7, 30, 90].map((n) => (
            <button
              key={n}
              onClick={() => choose(n)}
              aria-pressed={days === n}
              className={
                'rounded-md px-3 py-1.5 text-xs font-medium ' +
                (days === n
                  ? 'bg-blue-600 text-white'
                  : 'text-slate-400 hover:text-white')
              }
            >
              {n}d
            </button>
          ))}
        </div>
      }
    >
      {!data ? (
        <Feedback error={error} retry={retry} />
      ) : data.data.daily.length > 1 ? (
        <Plot key={days} series={data.data} />
      ) : (
        <p>No trend data available.</p>
      )}
    </Panel>
  )
}
