import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import { useAuth } from '../../context/AuthContext'
import type { TicketDetails } from '../../services/tickets'
import {
  changeLinks,
  LinkError,
  type LinkedAsset,
  type RecordsPage,
} from '../../services/assetHistory'
import RecordPages from '../assets/RecordPages'
import { Badge, Feedback } from '../assets/AssetUI'

type Page = RecordsPage<LinkedAsset>
function Picker({
  ticketId,
  save,
}: {
  ticketId: number
  save: (ids: number[]) => void
}) {
  const [selected, setSelected] = useState<LinkedAsset[]>([])
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const params = new URLSearchParams({ page: String(page), per_page: '5' })
  if (search.trim()) params.set('search', search.trim())
  const { data, error, retry } = useApiData<Page>(
    '/api/tickets/' + ticketId + '/asset-options?' + params,
  )
  return (
    <div className="mt-4 space-y-4 rounded-xl bg-slate-950/70 p-4">
      <label className="block">
        Find eligible equipment
        <input
          type="search"
          className="ticket-input"
          placeholder="Asset tag, name, manufacturer or model"
          maxLength={100}
          value={search}
          onChange={(e) => {
            setPage(1)
            setSearch(e.target.value)
          }}
        />
      </label>
      {!data ? (
        <Feedback error={error} retry={retry} />
      ) : (
        <>
          {!data.data.length && (
            <p role="status" className="text-slate-400">
              No eligible equipment found.
            </p>
          )}
          {data.data.map((a) => {
            const checked = selected.some((s) => s.id === a.id)
            return (
              <label
                key={a.id}
                className="flex cursor-pointer items-center gap-3 py-1"
              >
                <input
                  type="checkbox"
                  className="size-4 shrink-0"
                  checked={checked}
                  disabled={!checked && selected.length >= 25}
                  onChange={() =>
                    setSelected(
                      checked
                        ? selected.filter((s) => s.id !== a.id)
                        : [...selected, a],
                    )
                  }
                />
                <span>
                  <strong className="text-blue-300">{a.asset_tag}</strong> ·{' '}
                  {a.name}
                </span>
              </label>
            )
          })}
          <RecordPages
            label="Equipment search pages"
            meta={data.meta}
            change={setPage}
          />
        </>
      )}
      <div className="flex flex-wrap gap-2">
        {selected.map((a) => (
          <button
            key={a.id}
            type="button"
            aria-label={'Remove ' + a.asset_tag + ' from selection'}
            className="rounded-lg bg-blue-500/15 p-2 text-blue-200"
            onClick={() => setSelected(selected.filter((s) => s.id !== a.id))}
          >
            {a.asset_tag} ×
          </button>
        ))}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <span role="status">{selected.length} / 25 selected</span>
        <button
          type="button"
          className="ticket-primary"
          disabled={!selected.length || !!error}
          onClick={() => save(selected.map((s) => s.id))}
        >
          Link selected
        </button>
      </div>
    </div>
  )
}

export default function TicketAssets({
  ticket,
  busy,
  onBusy,
}: {
  ticket: TicketDetails
  busy: boolean
  onBusy: (v: boolean) => void
}) {
  const { user } = useAuth()
  const admin = user?.role === 'administrator'
  const editable =
    ticket.status !== 'closed' &&
    (admin ||
      (user?.role === 'requester' &&
        user.id === ticket.requester.id &&
        ticket.status === 'open'))
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const lock = useRef(false)
  const area = useRef<HTMLFieldSetElement>(null)
  const list = useApiData<Page>(
    '/api/tickets/' + ticket.id + '/assets?per_page=5&page=' + page,
  )
  async function save(change: { add: number[] } | { remove: number }) {
    if (busy || lock.current || !editable) return
    lock.current = true
    onBusy(true)
    setError('')
    setNotice('')
    try {
      await changeLinks(ticket.id, change)
      if (!area.current?.isConnected) return
      setNotice(
        'add' in change
          ? 'Equipment linked to this ticket.'
          : 'Equipment unlinked.',
      )
      setOpen(false)
      if ('add' in change) setPage(1)
      else if (page > 1 && list.data?.data.length === 1) setPage(page - 1)
      list.retry()
    } catch (reason) {
      setError(
        reason instanceof LinkError
          ? reason.message
          : 'Save not confirmed. Refresh the ticket before trying again.',
      )
    } finally {
      lock.current = false
      onBusy(false)
      requestAnimationFrame(() => area.current?.focus())
    }
  }
  return (
    <fieldset
      ref={area}
      tabIndex={-1}
      disabled={busy}
      aria-label="Linked equipment"
      className="min-w-0 scroll-mt-24 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-sm wrap-anywhere focus-visible:outline-blue-400"
    >
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold">Linked equipment</h2>
        {editable && (
          <button
            type="button"
            aria-expanded={open}
            className="rounded-lg border border-blue-400/40 px-3 py-2 text-blue-300 hover:bg-blue-400/10"
            onClick={() => {
              setOpen(!open)
              setNotice('')
              setError('')
            }}
          >
            {open ? 'Cancel' : 'Link equipment'}
          </button>
        )}
      </div>
      {error && (
        <p role="alert" className="mt-3 text-rose-300">
          {error}
        </p>
      )}
      {notice && (
        <p role="status" className="mt-3 text-emerald-300">
          {notice}
        </p>
      )}
      {editable && open && (
        <Picker ticketId={ticket.id} save={(add) => void save({ add })} />
      )}
      {!list.data ? (
        <Feedback error={list.error} retry={list.retry} />
      ) : (
        <>
          {!list.data.data.length && (
            <p className="mt-3 text-slate-400">No linked equipment visible.</p>
          )}
          {list.data.data.map((a) => (
            <div
              key={a.id}
              className="mt-4 flex flex-wrap items-center gap-3 border-t border-slate-800 pt-4"
            >
              <Link
                className="mr-auto min-w-0 text-blue-300 hover:underline"
                to={'/assets/' + a.id}
              >
                {a.asset_tag} · {a.name}
              </Link>
              <Badge status={a.status} />
              {admin && editable && !open && (
                <button
                  type="button"
                  className="p-2 text-rose-300"
                  aria-label={'Unlink ' + a.asset_tag}
                  onClick={() => {
                    if (
                      window.confirm(
                        'Unlink ' +
                          a.asset_tag +
                          ' from ticket #' +
                          ticket.id +
                          '? The equipment stays in inventory.',
                      )
                    )
                      void save({ remove: a.id })
                  }}
                >
                  Unlink
                </button>
              )}
            </div>
          ))}
          <RecordPages
            label="Linked equipment pages"
            meta={list.data.meta}
            change={setPage}
          />
        </>
      )}
    </fieldset>
  )
}
