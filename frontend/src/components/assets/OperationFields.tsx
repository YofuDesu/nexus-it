import { useState } from 'react'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import type { Options, Option, AssetPage } from '../../services/assets'
import { Feedback } from './AssetUI'

interface People {
  data: (Option & { role: string })[]
  meta: AssetPage['meta']
}
export function PersonPicker({
  id,
  technician = false,
  exclude,
  optional = false,
}: {
  id: number
  technician?: boolean
  exclude?: number
  optional?: boolean
}) {
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const params = new URLSearchParams({ page: String(page) })
  if (technician) params.set('role', 'technician')
  if (search.trim()) params.set('search', search.trim())
  const result = useApiData<People>(
    '/api/assets/' + id + '/recipients?' + params,
  )
  const label = technician ? 'Technician' : 'Employee'
  const users = result.data?.data.filter((u) => u.id !== exclude)
  const last = result.data?.meta.last_page ?? 1
  return (
    <div className="rounded-xl border border-slate-700 p-4 space-y-3">
      <label className="block">
        Find {label.toLowerCase()} by name
        <input
          type="search"
          className="ticket-input"
          value={search}
          maxLength={100}
          onKeyDown={(e) => {
            if (e.key === 'Enter') e.preventDefault()
          }}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
      </label>
      {users ? (
        <>
          <label className="block">
            {optional ? 'Reassign technician (optional)' : label}
            <select
              key={params.toString()}
              className="ticket-input"
              required={!optional}
              name={technician ? 'technician_id' : 'user_id'}
              defaultValue=""
            >
              <option value="">
                {optional
                  ? 'Keep current technician'
                  : 'Choose ' + label.toLowerCase()}
              </option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name} · #{u.id} · {u.role}
                </option>
              ))}
            </select>
          </label>
          {!users.length && (
            <p role="status">No eligible matches on this page.</p>
          )}
          {last > 1 && (
            <div className="flex flex-wrap items-center justify-between gap-2">
              <button
                type="button"
                disabled={page === 1}
                className="p-2 text-blue-300 disabled:opacity-40"
                onClick={() => setPage(page - 1)}
              >
                Previous
              </button>
              <span>
                {page} / {last}
              </span>
              <button
                type="button"
                disabled={page >= last}
                className="p-2 text-blue-300 disabled:opacity-40"
                onClick={() => setPage(page + 1)}
              >
                Next
              </button>
            </div>
          )}
        </>
      ) : (
        <div>
          <Feedback error={result.error} retry={result.retry} />
        </div>
      )}
    </div>
  )
}

export function MoveFields({
  source,
  required,
}: {
  source: number
  required: boolean
}) {
  const [moving, setMoving] = useState(required)
  const result = useApiData<{ data: Options }>(
    moving ? '/api/assets/options' : null,
  )
  const locations = result.data?.data.locations.filter((l) => l.id !== source)
  return (
    <>
      {!required && (
        <label className="flex items-center gap-3 py-2">
          <input
            name="moving"
            type="checkbox"
            className="size-4"
            checked={moving}
            onChange={(e) => setMoving(e.target.checked)}
          />
          Move to another location too
        </label>
      )}
      {moving &&
        (locations ? (
          <>
            <label>
              Destination
              <select
                className="ticket-input"
                name="to_location_id"
                required
                defaultValue=""
              >
                <option value="">Select location</option>
                {locations.map((l) => (
                  <option key={l.id} value={l.id}>
                    {[l.site, l.name, l.code].filter(Boolean).join(' · ')}
                  </option>
                ))}
              </select>
            </label>
            {!locations.length && (
              <p role="status">No other active locations are available.</p>
            )}
            <label>
              Transfer reason
              <input
                className="ticket-input"
                name="reason"
                required
                maxLength={255}
              />
            </label>
          </>
        ) : (
          <Feedback error={result.error} retry={result.retry} />
        ))}
    </>
  )
}
