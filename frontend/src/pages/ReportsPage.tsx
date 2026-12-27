import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useSearchParams } from 'react-router'
import Icon from '../components/layout/Icon'
import ReportFilters from '../components/reports/ReportFilters'
import ReportSummary from '../components/reports/ReportSummary'
import ReportTable from '../components/reports/ReportTable'
import { usePageFocus } from '../hooks/usePageFocus'
import { useTicketData as usePreview } from '../hooks/useTicketData'
import {
  downloadReport,
  names,
  type Preview,
  type Report,
} from '../services/reports'

const secondary =
  'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-700 px-3 py-2 text-sm hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-45'
const dates = {
  activity: 'Event date',
  tickets: 'Ticket creation date',
  assets: 'Registration date',
  maintenance: 'Service start date',
}

export default function ReportsPage() {
  const { pathname } = useLocation()
  const [params] = useSearchParams()
  const type = params.get('type')
  const report =
    pathname === '/activity-logs'
      ? 'activity'
      : type === 'assets' || type === 'maintenance'
        ? type
        : 'tickets'
  return <Explorer key={report} report={report} />
}

function Explorer({ report }: { report: Report }) {
  const [params, setParams] = useSearchParams()
  const applied = new URLSearchParams(params)
  for (const key of ['type', 'page', 'per_page']) applied.delete(key)
  const query = applied.toString()
  const activity = report === 'activity'
  const path = activity ? '/api/activity-logs' : '/api/reports/' + report
  const api = new URLSearchParams(params)
  api.delete('type')
  const { data, error, retry } = usePreview<Preview>(path + '?' + api)
  const { target, requestFocus } = usePageFocus(Boolean(data || error))
  const [edit, setEdit] = useState<{ base: string; value: URLSearchParams }>()
  const draft = edit?.base === query ? edit.value : applied
  const dirty = draft.toString() !== query
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const download = useRef<AbortController | null>(null)
  useEffect(() => () => download.current?.abort(), [])
  const overLimit = data && data.meta.total > data.meta.export_limit

  function show(
    filters: URLSearchParams,
    page = 1,
    size = params.get('per_page') ?? '25',
  ) {
    const next = new URLSearchParams(filters)
    if (!activity) next.set('type', report)
    if (page > 1) next.set('page', String(page))
    if (size !== '25') next.set('per_page', size)
    setEdit(undefined)
    setFailure('')
    if (next.toString() === params.toString()) retry()
    else setParams(next)
  }

  async function exportRows() {
    const controller = new AbortController()
    download.current = controller
    setFailure('')
    setBusy(true)
    try {
      await downloadReport(report, query, controller.signal)
    } catch (reason) {
      if (!controller.signal.aborted)
        setFailure(
          reason instanceof Error
            ? reason.message
            : 'Download failed. Try again.',
        )
    } finally {
      if (!controller.signal.aborted) setBusy(false)
    }
  }

  return (
    <div className="space-y-5 text-sm text-white">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
            {activity ? 'Activity logs' : 'Operational reports'}
          </h1>
          <p className="mt-2 text-slate-400">
            {activity
              ? 'Review account, ticket, asset and knowledge base events.'
              : 'Filter records and download all matching rows.'}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button
            className={secondary}
            disabled={busy}
            onClick={() => {
              setFailure('')
              retry()
            }}
          >
            <Icon name="refresh" />
            Refresh
          </button>
          <button
            className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-semibold hover:bg-blue-500 disabled:cursor-not-allowed disabled:opacity-50"
            disabled={!data?.meta.total || dirty || busy || overLimit}
            onClick={exportRows}
          >
            <Icon name="download" />
            {busy ? 'Preparing…' : 'Export CSV'}
          </button>
        </div>
      </div>
      {!activity && (
        <nav
          aria-label="Report type"
          className="flex flex-wrap gap-1 border-b border-slate-800"
        >
          {(['tickets', 'assets', 'maintenance'] as const).map((type) => (
            <Link
              key={type}
              to={'/reports?type=' + type}
              aria-current={type === report ? 'page' : undefined}
              className={
                'border-b-2 px-2 py-3 font-medium sm:px-5 ' +
                (type === report
                  ? 'border-blue-400 text-blue-300'
                  : 'border-transparent text-slate-400 hover:text-white')
              }
            >
              {names[type]}
            </Link>
          ))}
        </nav>
      )}
      <p className="text-xs text-slate-400">
        {dates[report]} · Both dates included
        {data ? ' · ' + data.meta.timezone : ''}
        {!activity ? ' · Current record values' : ''}
      </p>
      <ReportFilters
        report={report}
        draft={draft}
        update={(value) => setEdit({ base: query, value })}
        apply={(value) => show(value, 1, '25')}
      />
      {dirty && (
        <p role="status" className="text-amber-300">
          Filters changed. Apply them to update the results and enable export.
        </p>
      )}
      {failure && (
        <p role="alert" className="text-rose-300">
          {failure}
        </p>
      )}
      {overLimit && (
        <p role="status" className="text-amber-300">
          Narrow your filters to {data.meta.export_limit.toLocaleString()}{' '}
          records or fewer to export.
        </p>
      )}
      {data && <ReportSummary result={data} />}
      <div
        ref={target}
        tabIndex={-1}
        className="scroll-mt-24 rounded-2xl border border-slate-800 bg-slate-900 focus:outline-blue-400"
      >
        {error ? (
          <div role="alert" className="space-y-3 p-5">
            <p className="text-rose-300">{error}</p>
            <button className={secondary} onClick={retry}>
              Try again
            </button>
          </div>
        ) : !data ? (
          <p role="status" className="p-6 text-slate-400">
            Loading records…
          </p>
        ) : (
          <>
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-5 py-4">
              <h2 className="font-semibold">
                {activity ? 'Recent activity' : names[report]} · Newest first
              </h2>
              <label className="text-xs text-slate-300">
                Rows per page
                <select
                  className="ml-2 rounded-lg bg-slate-800 p-2"
                  disabled={dirty}
                  value={data.meta.per_page}
                  onChange={(e) => show(applied, 1, e.target.value)}
                >
                  {[10, 25, 50, 100].map((n) => (
                    <option key={n}>{n}</option>
                  ))}
                </select>
              </label>
            </div>
            {data.data.length ? (
              <ReportTable rows={data.data} report={report} />
            ) : (
              <div className="space-y-3 p-8 text-center">
                <p role="status">No records on this page.</p>
                <button
                  className={secondary}
                  onClick={() => show(new URLSearchParams(), 1, '25')}
                >
                  Clear filters
                </button>
              </div>
            )}
            {data.meta.last_page > 1 && (
              <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 p-4 text-xs">
                <button
                  className={secondary}
                  disabled={dirty || data.meta.current_page <= 1}
                  onClick={() => {
                    requestFocus()
                    show(applied, data.meta.current_page - 1)
                  }}
                >
                  Previous
                </button>
                <span aria-live="polite">
                  Page {data.meta.current_page} of {data.meta.last_page}
                </span>
                <button
                  className={secondary}
                  disabled={
                    dirty || data.meta.current_page >= data.meta.last_page
                  }
                  onClick={() => {
                    requestFocus()
                    show(applied, data.meta.current_page + 1)
                  }}
                >
                  Next
                </button>
              </div>
            )}
          </>
        )}
      </div>
    </div>
  )
}
