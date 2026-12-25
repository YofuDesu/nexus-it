import { Link, useSearchParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { usePageFocus } from '../hooks/usePageFocus'
import {
  statuses,
  statusColors,
  conditions,
  type AssetPage,
  type Summary,
  type Options,
} from '../services/assets'
import { Badge, Feedback } from '../components/assets/AssetUI'

function SummaryCards({
  selected,
  choose,
}: {
  selected: string
  choose: (status: string) => void
}) {
  const { data, error, retry } = useApiData<{ data: Summary }>(
    '/api/assets/summary',
  )
  if (!data) return <Feedback error={error} retry={retry} />
  return (
    <div
      aria-label="Inventory totals before filtering"
      role="group"
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6"
    >
      {(['all', ...statuses] as const).map((key) => {
        const value = key === 'all' ? '' : key
        return (
          <button
            key={key}
            aria-pressed={selected === value}
            onClick={() => choose(value)}
            className={
              'rounded-xl border p-4 text-left transition-colors hover:border-blue-400 ' +
              (selected === value
                ? 'border-blue-500 bg-blue-500/15'
                : 'border-slate-800 bg-slate-900')
            }
          >
            <span
              className={
                'flex items-center gap-2 text-xs font-medium capitalize ' +
                (key === 'all' ? 'text-slate-200' : statusColors[key])
              }
            >
              <span className="size-2 rounded-full bg-current" />
              {key === 'all' ? 'All assets' : key}
            </span>
            <span className="mt-2 block text-2xl font-semibold tabular-nums">
              {(key === 'all'
                ? data.data.total
                : data.data.statuses[key]
              ).toLocaleString()}
            </span>
          </button>
        )
      })}
    </div>
  )
}

export default function InventoryPage() {
  const { user } = useAuth()
  const admin = user?.role === 'administrator'
  const [params, setParams] = useSearchParams()
  const filters = new URLSearchParams()
  for (const key of [
    'search',
    'condition',
    'category_id',
    'location_id',
    'status',
    'page',
  ]) {
    const value = params.get(key)
    if (value && (admin || !key.endsWith('_id'))) filters.set(key, value)
  }
  const options = useApiData<{ data: Options }>(
    admin ? '/api/assets/options' : null,
  )
  const { data, error, retry } = useApiData<AssetPage>(
    '/api/assets?' + filters.toString(),
  )
  const { target, requestFocus } = usePageFocus(!!data)
  const status = filters.get('status') || ''
  const meta = data?.meta
  function change(key: string, value: string) {
    const next = new URLSearchParams(filters)
    if (key !== 'page') next.delete('page')
    if (value) next.set(key, value)
    else next.delete(key)
    if (next.toString() === filters.toString()) return
    if (key === 'page') requestFocus()
    setParams(next)
  }
  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-3xl font-bold tracking-tight">
            {user?.role === 'requester' ? 'My equipment' : 'Asset inventory'}
          </h1>
          <p className="mt-2 text-sm text-slate-400">
            {admin
              ? 'All registered equipment'
              : user?.role === 'technician'
                ? 'Equipment issued to you or linked to your support work'
                : 'Equipment currently issued to you'}{' '}
            · Select a total to filter by status.
          </p>
        </div>
        {admin && (
          <Link to="/assets/new" className="ticket-primary">
            <span aria-hidden="true">+</span> Register asset
          </Link>
        )}
      </div>
      <SummaryCards
        selected={status}
        choose={(value) => change('status', value)}
      />
      <section className="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900">
        <form
          key={filters.toString()}
          className="grid items-end gap-4 border-b border-slate-800 p-5 text-sm sm:grid-cols-2 xl:grid-cols-4"
          onSubmit={(event) => {
            event.preventDefault()
            const next = new URLSearchParams()
            for (const [key, value] of new FormData(event.currentTarget)) {
              const text = String(value).trim()
              if (text) next.set(key, text)
            }
            setParams(next)
          }}
        >
          <label className="sm:col-span-2">
            Search equipment
            <input
              type="search"
              name="search"
              maxLength={100}
              className="ticket-input"
              defaultValue={filters.get('search') || ''}
              placeholder={
                'Tag, name, make, model' + (admin ? ' or serial' : '')
              }
            />
          </label>
          <label>
            Status
            <select
              name="status"
              defaultValue={status}
              className="ticket-input capitalize"
            >
              <option value="">All statuses</option>
              {statuses.map((s) => (
                <option key={s} value={s}>
                  {s}
                </option>
              ))}
            </select>
          </label>
          <label>
            Condition
            <select
              name="condition"
              defaultValue={filters.get('condition') || ''}
              className="ticket-input capitalize"
            >
              <option value="">All conditions</option>
              {conditions.map((s) => (
                <option key={s} value={s}>
                  {s}
                </option>
              ))}
            </select>
          </label>
          {admin && options.data && (
            <>
              <label>
                Category
                <select
                  name="category_id"
                  className="ticket-input"
                  defaultValue={filters.get('category_id') || ''}
                >
                  <option value="">All categories</option>
                  {options.data.data.categories.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name}
                    </option>
                  ))}
                </select>
              </label>
              <label>
                Location
                <select
                  name="location_id"
                  className="ticket-input"
                  defaultValue={filters.get('location_id') || ''}
                >
                  <option value="">All locations</option>
                  {options.data.data.locations.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name} · {o.code}
                    </option>
                  ))}
                </select>
              </label>
            </>
          )}
          {admin && !options.data && (
            <Feedback error={options.error} retry={options.retry} />
          )}
          <div className="flex flex-wrap items-center gap-4 sm:col-span-2 xl:justify-end">
            <button
              type="reset"
              onClick={() => setParams({})}
              className="p-3 text-slate-300 hover:text-white"
            >
              Reset
            </button>
            <button className="ticket-primary">Apply filters</button>
          </div>
        </form>
        <div ref={target} tabIndex={-1} className="scroll-mt-24">
          {!data ? (
            <div className="px-5">
              <Feedback error={error} retry={retry} />
            </div>
          ) : (
            <>
              <div role="status" className="px-5 py-4 text-sm text-slate-300">
                {data.meta.total} {data.meta.total === 1 ? 'result' : 'results'}
                {status && <span className="capitalize"> · {status}</span>}
              </div>
              {!data.data.length ? (
                <div className="p-8 text-center">
                  <h2 className="font-semibold">
                    {filters.size
                      ? 'No matching equipment'
                      : 'No equipment to display'}
                  </h2>
                  {filters.size > 0 && (
                    <button
                      className="mt-3 text-blue-300"
                      onClick={() => setParams({})}
                    >
                      Clear filters
                    </button>
                  )}
                </div>
              ) : (
                <>
                  <div
                    aria-hidden="true"
                    className="hidden grid-cols-[2fr_1fr_1fr_1fr_8rem] gap-4 bg-slate-950/60 px-5 py-3 text-xs tracking-wider text-slate-400 uppercase xl:grid"
                  >
                    {[
                      'Equipment',
                      'Category',
                      'Location',
                      'Condition',
                      'Status',
                    ].map((k) => (
                      <span key={k}>{k}</span>
                    ))}
                  </div>
                  <ul>
                    {data.data.map((a) => (
                      <li key={a.id}>
                        <Link
                          to={'/assets/' + a.id + '?' + filters}
                          className="grid grid-cols-2 items-center gap-3 border-t border-slate-800 px-5 py-4 text-sm wrap-anywhere hover:bg-blue-500/10 focus-visible:-outline-offset-2 xl:grid-cols-[2fr_1fr_1fr_1fr_8rem] xl:gap-4"
                        >
                          <div className="col-span-2 xl:col-span-1">
                            <p className="font-semibold text-blue-300">
                              {a.name}
                            </p>
                            <p className="mt-1 font-mono text-xs text-slate-400">
                              {a.asset_tag}
                            </p>
                            <p className="mt-1 text-xs text-slate-400">
                              {a.manufacturer} {a.model}
                            </p>
                          </div>
                          <div>
                            <span className="block text-xs text-slate-400 xl:sr-only">
                              Category
                            </span>
                            {a.category.name}
                          </div>
                          <div>
                            <span className="block text-xs text-slate-400 xl:sr-only">
                              Location
                            </span>
                            {a.location.name}
                            <p className="text-xs text-slate-400">
                              {a.location.code}
                            </p>
                          </div>
                          <div className="capitalize">
                            <span className="block text-xs text-slate-400 xl:sr-only">
                              Condition
                            </span>
                            {a.condition}
                          </div>
                          <div>
                            <Badge status={a.status} />
                          </div>
                        </Link>
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </>
          )}
        </div>
        {meta && meta.last_page > 1 && (
          <nav
            aria-label="Inventory pages"
            className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 p-4 text-sm"
          >
            <button
              className="rounded-lg border border-slate-700 p-3 disabled:opacity-40"
              disabled={meta.current_page <= 1}
              onClick={() => change('page', String(meta.current_page - 1))}
            >
              Previous
            </button>
            <span>
              {meta.current_page} / {meta.last_page}
            </span>
            <button
              className="rounded-lg border border-slate-700 p-3 disabled:opacity-40"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => change('page', String(meta.current_page + 1))}
            >
              Next
            </button>
          </nav>
        )}
      </section>
    </div>
  )
}
