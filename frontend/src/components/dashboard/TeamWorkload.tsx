import { useState } from 'react'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import type { Workload } from '../../services/dashboard'
import Panel, { Feedback } from './Panel'

export default function TeamWorkload() {
  const [page, setPage] = useState(1)
  const { data, error, retry } = useApiData<{ data: Workload }>(
    '/api/dashboard/workload?per_page=5&page=' + page,
  )
  const rows = data?.data.technicians ?? []
  const max = Math.max(
    1,
    ...rows.flatMap((r) => [r.active_tickets, r.open_maintenance]),
  )
  const meta = data?.data.meta
  return (
    <Panel
      title="Technician workload"
      action={
        <span className="text-xs text-slate-400">Current assignments</span>
      }
    >
      {!meta ? (
        <Feedback error={error} retry={retry} />
      ) : (
        <>
          <div className="mb-4 flex flex-wrap gap-4 text-xs">
            <span className="text-blue-300">● Active tickets</span>
            <span className="text-amber-300">● Open maintenance</span>
          </div>
          {rows.length === 0 && <p>No technicians on this page.</p>}
          {rows.map((r) => (
            <div
              key={r.id}
              className="grid items-center gap-2 border-t border-slate-800 py-3 text-sm sm:grid-cols-[minmax(0,1fr)_2fr_6rem] sm:gap-6"
            >
              <strong className="wrap-anywhere">{r.name}</strong>
              <div>
                {[r.active_tickets, r.open_maintenance].map((value, i) => (
                  <div key={i} className="flex items-center gap-3">
                    <div className="h-2 flex-1 rounded-full bg-slate-800">
                      <div
                        className={
                          'h-full rounded-full ' +
                          (i ? 'bg-amber-400' : 'bg-blue-400')
                        }
                        style={{ width: (100 * value) / max + '%' }}
                      />
                    </div>
                    <span className="min-w-7 text-right">
                      <span className="sr-only">
                        {i ? 'Open maintenance' : 'Active tickets'}{' '}
                      </span>
                      {value}
                    </span>
                  </div>
                ))}
              </div>
              <span
                className={
                  'text-xs sm:text-right ' +
                  (r.urgent_active ? 'text-rose-300' : 'text-slate-400')
                }
              >
                {r.urgent_active} urgent
              </span>
            </div>
          ))}
          {(meta.last_page > 1 || page > 1) && (
            <nav
              aria-label="Workload pages"
              className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm"
            >
              <button
                disabled={page === 1}
                className="p-2 text-blue-300 disabled:opacity-40"
                onClick={() => setPage(Math.min(page - 1, meta.last_page))}
              >
                Previous
              </button>
              <span>
                {page} / {meta.last_page}
              </span>
              <button
                disabled={page >= meta.last_page}
                className="p-2 text-blue-300 disabled:opacity-40"
                onClick={() => setPage(page + 1)}
              >
                Next
              </button>
            </nav>
          )}
        </>
      )}
    </Panel>
  )
}
