import { usePageFocus } from '../../hooks/usePageFocus'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTicketData } from '../../hooks/useTicketData'
import {
  postTicketMessage,
  TicketError,
  type HistoryPage,
  type MessageChannel,
  type TicketDetails,
} from '../../services/tickets'

export type HistorySection = MessageChannel | 'activities'

const labels = {
  comments: 'Public comments',
  notes: 'Private notes',
  activities: 'Activity timeline',
}
const pageSize = 10
interface Props {
  ticket: TicketDetails
  staff: boolean
  busy: boolean
  onPosting: (value: boolean) => void
  section: HistorySection
  onSelect: (section: HistorySection) => void
  drafts: Record<MessageChannel, string>
  onDraft: (channel: MessageChannel, value: string) => void
}

export default function TicketHistory(props: Props) {
  const { staff, section, busy, onSelect } = props
  const sections: HistorySection[] = staff
    ? ['comments', 'notes', 'activities']
    : ['comments', 'activities']
  if (!sections.includes(section)) return null
  return (
    <section
      aria-label="Ticket conversation and history"
      className="rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-6"
    >
      <div
        role="group"
        aria-label="Show ticket section"
        className="mb-5 flex flex-wrap gap-1 border-b border-slate-800 pb-4"
      >
        {sections.map((item) => (
          <button
            key={item}
            type="button"
            aria-pressed={section === item}
            disabled={busy}
            onClick={() => onSelect(item)}
            className={
              'rounded-lg px-3 py-2.5 text-sm font-medium ' +
              (item !== section
                ? 'text-slate-300 hover:bg-slate-800'
                : item === 'notes'
                  ? 'bg-amber-400/15 text-amber-200'
                  : 'bg-blue-500/15 text-blue-300')
            }
          >
            {labels[item]}
          </button>
        ))}
      </div>
      <HistoryPanel key={section} {...props} />
    </section>
  )
}

function HistoryPanel({
  ticket,
  section,
  busy,
  onPosting,
  drafts,
  onDraft,
}: Props) {
  const [page, setPage] = useState(1)
  const [problem, setProblem] = useState('')
  const [notice, setNotice] = useState('')
  const pending = useRef<AbortController | null>(null)
  useEffect(() => () => pending.current?.abort(), [])
  const { data, error, retry } = useTicketData<HistoryPage>(
    `/api/tickets/${ticket.id}/${section}?page=${page}&per_page=${pageSize}`,
  )
  const { target, requestFocus } = usePageFocus(Boolean(data || error))
  function goTo(next: number) {
    setNotice('')
    requestFocus()
    setPage(next)
  }
  const internal = section === 'notes'
  const body = section === 'activities' ? '' : drafts[section]
  const closed = ticket.status === 'closed'
  const count = Array.from(body).length

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (
      section === 'activities' ||
      closed ||
      !data ||
      busy ||
      pending.current ||
      !body.trim() ||
      count > 5000
    )
      return
    const controller = new AbortController()
    pending.current = controller
    onPosting(true)
    setNotice('')
    setProblem('')
    try {
      const result = await postTicketMessage(
        ticket.id,
        section,
        body.trim(),
        controller.signal,
      )
      if (controller.signal.aborted) return
      onDraft(section, '')
      setNotice(result.message)
      setPage(Math.ceil((data.meta.total + 1) / pageSize))
      retry()
    } catch (reason) {
      if (!controller.signal.aborted) {
        setProblem(
          reason instanceof TicketError
            ? reason.message
            : 'Could not confirm delivery. Refresh before retrying to avoid a duplicate.',
        )
      }
    } finally {
      pending.current = null
      if (!controller.signal.aborted) onPosting(false)
    }
  }

  return (
    <div
      ref={target}
      role="region"
      aria-label={`${labels[section]}, page ${page}`}
      tabIndex={-1}
      className="scroll-mt-24 space-y-5 text-sm focus-visible:outline-blue-300"
    >
      <h2 className="sr-only">{labels[section]}</h2>
      {internal ? (
        <p className="rounded-lg border border-amber-400/25 bg-amber-400/5 p-3 text-amber-200">
          Private to administrators and the assigned technician. The requester
          cannot see these notes.
        </p>
      ) : (
        section === 'comments' && (
          <p className="text-slate-300">
            Visible to the requester and support staff with ticket access.
          </p>
        )
      )}
      {notice && (
        <p role="status" className="text-emerald-300">
          {notice}
        </p>
      )}
      {error ? (
        <p role="alert" className="text-rose-300">
          {error}{' '}
          <button type="button" onClick={retry} className="underline">
            Retry
          </button>
        </p>
      ) : !data ? (
        <p role="status">Loading {labels[section].toLowerCase()}…</p>
      ) : (
        <>
          {data.data.length === 0 ? (
            <p className="py-4 text-center text-slate-400">
              {section === 'activities'
                ? 'No activity recorded yet.'
                : internal
                  ? 'No private notes yet.'
                  : 'No public comments yet.'}
            </p>
          ) : (
            <ol className="ml-2 border-l border-slate-700">
              {data.data.map((entry) => (
                <li key={entry.id} className="relative pb-6 pl-5 last:pb-0">
                  <span
                    aria-hidden="true"
                    className={
                      'absolute top-1.5 -left-1.5 size-3 rounded-full ring-4 ring-slate-900 ' +
                      (internal ? 'bg-amber-300' : 'bg-blue-400')
                    }
                  />
                  <div className="flex flex-wrap items-baseline justify-between gap-1">
                    <span className="font-semibold wrap-anywhere">
                      {'actor' in entry ? entry.actor.name : entry.author.name}
                    </span>
                    <time
                      className="text-xs text-slate-400"
                      dateTime={entry.created_at}
                    >
                      {new Date(entry.created_at).toLocaleString()}
                    </time>
                  </div>
                  <p className="mt-1 leading-6 whitespace-pre-wrap text-slate-300 wrap-anywhere">
                    {'body' in entry ? entry.body : entry.description}
                  </p>
                </li>
              ))}
            </ol>
          )}
          {data.meta.last_page > 1 && (
            <div className="flex flex-wrap items-center justify-between gap-2 text-slate-300">
              <button
                type="button"
                className="py-2 text-blue-300 disabled:text-slate-500"
                disabled={busy || page <= 1}
                onClick={() => goTo(page - 1)}
              >
                Previous
              </button>
              <span>
                Page {page} of {data.meta.last_page}
              </span>
              <button
                type="button"
                className="py-2 text-blue-300 disabled:text-slate-500"
                disabled={busy || page >= data.meta.last_page}
                onClick={() => goTo(page + 1)}
              >
                Next
              </button>
            </div>
          )}
        </>
      )}
      {section !== 'activities' &&
        (closed ? (
          <p className="border-t border-slate-800 pt-4 text-slate-400">
            This ticket is closed and read-only.
          </p>
        ) : (
          <form
            onSubmit={submit}
            className="space-y-3 border-t border-slate-800 pt-5"
          >
            <label htmlFor={section} className="block font-medium">
              {internal ? 'New private note' : 'New public comment'}
            </label>
            <textarea
              id={section}
              rows={4}
              value={body}
              required
              disabled={busy}
              aria-describedby="message-count"
              onChange={(event) => {
                onDraft(section, event.target.value)
                setProblem('')
                setNotice('')
              }}
              className={
                'w-full text-base resize-y rounded-lg border bg-slate-950 p-3 leading-6 focus:outline-2 ' +
                (internal
                  ? 'border-amber-400/40 focus:outline-amber-400'
                  : 'border-slate-700 focus:outline-blue-400')
              }
            />
            {problem && (
              <p role="alert" className="text-rose-300">
                {problem}
              </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
              <span
                id="message-count"
                className={count > 5000 ? 'text-rose-300' : 'text-slate-400'}
              >
                {count} / 5000
              </span>
              <button
                type="submit"
                disabled={!data || busy || !body.trim() || count > 5000}
                className={
                  'rounded-lg px-4 py-3 font-medium disabled:cursor-not-allowed disabled:opacity-50 ' +
                  (internal
                    ? 'bg-amber-300 text-slate-950 hover:bg-amber-200'
                    : 'bg-blue-600 text-white hover:bg-blue-500')
                }
              >
                {busy
                  ? 'Please wait…'
                  : internal
                    ? 'Save private note'
                    : 'Post public comment'}
              </button>
            </div>
          </form>
        ))}
    </div>
  )
}
