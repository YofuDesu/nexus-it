import { Link, useLocation, useSearchParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { usePageFocus } from '../hooks/usePageFocus'
import type { WorkPage } from '../services/equipment'
import { Feedback } from '../components/assets/AssetUI'

export default function MaintenancePage() {
  const admin = useAuth().user?.role === 'administrator'
  const { state } = useLocation()
  const [params, set] = useSearchParams()
  const current =
    admin && params.get('state') === 'completed' ? 'completed' : 'open'
  const kind = params.get('kind') || ''
  const query = new URLSearchParams({
    state: current,
    page: params.get('page') || '1',
  })
  if (kind) query.set('kind', kind)
  const { data, error, retry } = useApiData<WorkPage>(
    '/api/maintenance?' + query,
  )
  const { target, requestFocus } = usePageFocus(!!data)
  function change(key: string, value: string) {
    if (key === 'page') requestFocus()
    else query.delete('page')
    if (value) query.set(key, value)
    else query.delete(key)
    set(query)
  }
  return (
    <>
      <h1 className="text-3xl font-bold">
        {admin ? 'Maintenance' : 'My maintenance work'}
      </h1>
      {typeof state?.completed === 'string' && (
        <p role="status" className="mt-4 text-emerald-300">
          Work completed for {state.completed}.
        </p>
      )}
      <p className="mt-2 text-sm text-slate-400">
        {admin
          ? 'Start work from an available or shared asset.'
          : 'Open work assigned to you.'}
      </p>
      <div className="mt-6 flex flex-wrap items-end gap-4 text-sm">
        {admin && (
          <label>
            Work status
            <select
              className="ticket-input"
              value={current}
              onChange={(e) => change('state', e.target.value)}
            >
              <option value="open">Open</option>
              <option value="completed">Completed</option>
            </select>
          </label>
        )}
        <label>
          Service type
          <select
            className="ticket-input"
            value={kind}
            onChange={(e) => change('kind', e.target.value)}
          >
            <option value="">All types</option>
            <option value="repair">Repair</option>
            <option value="preventive">Preventive</option>
            <option value="inspection">Inspection</option>
          </select>
        </label>
        <button
          className="rounded-lg border border-slate-700 px-4 py-3"
          onClick={retry}
        >
          Refresh
        </button>
      </div>
      <section
        ref={target}
        tabIndex={-1}
        className="mt-6 scroll-mt-24 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-sm wrap-anywhere"
      >
        {!data ? (
          <Feedback error={error} retry={retry} />
        ) : (
          <>
            <p role="status" className="pb-4 text-slate-400">
              {data.meta.total
                ? data.meta.total + ' records'
                : 'No matching maintenance records.'}
            </p>
            {data.data.map((w) => (
              <article
                key={w.id}
                className="space-y-2 border-t border-slate-800 py-5"
              >
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <Link
                    className="font-semibold text-blue-300 hover:underline"
                    to={'/assets/' + w.asset_id}
                  >
                    {w.asset_tag} →
                  </Link>
                  <span className="capitalize text-slate-300">
                    {w.kind} #{w.id} · {w.outcome || 'Open'}
                  </span>
                </div>
                <p>{w.issue}</p>
                <p className="text-slate-400">
                  {w.technician.name} · Started{' '}
                  {new Date(w.started_at).toLocaleString()}
                </p>
                {w.completed_at && (
                  <p>Completed {new Date(w.completed_at).toLocaleString()}</p>
                )}
                {admin && w.cost != null && <p>PHP {w.cost}</p>}
                {w.work_performed && (
                  <details>
                    <summary className="text-blue-300">Work performed</summary>
                    <p className="mt-2 whitespace-pre-wrap">
                      {w.work_performed}
                    </p>
                  </details>
                )}
              </article>
            ))}
            {data.meta.last_page > 1 && (
              <div className="flex flex-wrap items-center justify-between">
                <button
                  className="p-3 disabled:opacity-40"
                  disabled={data.meta.current_page === 1}
                  onClick={() =>
                    change('page', String(data.meta.current_page - 1))
                  }
                >
                  Previous
                </button>
                {data.meta.current_page} / {data.meta.last_page}
                <button
                  className="p-3 disabled:opacity-40"
                  disabled={data.meta.current_page >= data.meta.last_page}
                  onClick={() =>
                    change('page', String(data.meta.current_page + 1))
                  }
                >
                  Next
                </button>
              </div>
            )}
          </>
        )}
      </section>
    </>
  )
}
