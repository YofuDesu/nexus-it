import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { refreshNotifications } from '../hooks/useNotifications'
import { AuthApiError, decideRegistration } from '../services/authService'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { usePageFocus } from '../hooks/usePageFocus'

interface Applicant {
  id: number
  name: string
  email: string
  created_at: string
}

interface Queue {
  data: Applicant[]
  meta: { total: number; current_page: number; last_page: number }
}

type Choice = { id: number; decision: 'approved' | 'rejected' }

const button = 'rounded-lg px-4 py-2.5 text-sm font-semibold disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-300'
const secondary = button + ' border border-slate-700 hover:bg-slate-800'
const approve = button + ' bg-blue-600 hover:bg-blue-500'
const reject = button + ' border border-rose-700 text-rose-300 hover:bg-rose-950'

export default function ApprovalsPage() {
  const [params] = useSearchParams()
  const applicant = params.get('applicant')
  const focus = applicant && /^[1-9][0-9]*$/.test(applicant) ? applicant : null
  return <ApprovalQueue key={focus ?? 'all'} applicant={focus} />
}

function ApprovalQueue({ applicant }: { applicant: string | null }) {
  const [page, setPage] = useState(1)
  const [choice, setChoice] = useState<Choice | null>(null)
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState('')
  const [failure, setFailure] = useState('')
  const url = '/api/account-approvals?page=' + page + (applicant ? '&applicant=' + applicant : '')
  const { data, error, retry } = useApiData<Queue>(url)
  const { target, requestFocus } = usePageFocus(Boolean(data || error))

  function load(next: number) {
    setChoice(null)
    requestFocus()
    if (page === next) retry()
    else setPage(next)
  }

  async function confirmDecision(selected: Choice) {
    if (busy || !data) return
    setBusy(true)
    setNotice('')
    setFailure('')
    try {
      const result = await decideRegistration(selected.id, selected.decision)
      setNotice(result.message)
      load(page > 1 && data.data.length === 1 ? page - 1 : page)
    } catch (reason) {
      setFailure(reason instanceof AuthApiError
        ? reason.message
        : 'Unable to confirm the result. Refresh the list before trying again.')
      load(page)
    } finally {
      refreshNotifications()
      setBusy(false)
    }
  }

  return (
    <section className="mx-auto max-w-4xl space-y-6 text-slate-100">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Account approvals</h1>
          <p className="mt-2 text-sm text-slate-400">
            Check the name and email before granting requester access.
          </p>
        </div>
        <button className={secondary} disabled={busy} onClick={() => {
          setNotice('')
          setFailure('')
          load(1)
        }}>Refresh</button>
      </header>
      {applicant && (
        <Link to="/account-approvals" className="inline-block text-sm font-semibold text-blue-300 hover:underline">
          ← All pending requests
        </Link>
      )}
      {notice && <p role="status" className="text-emerald-300">{notice}</p>}
      {(failure || error) && <p role="alert" className="text-rose-300">{failure || error}</p>}
      <div ref={target} tabIndex={-1} className="scroll-mt-24 rounded-xl border border-slate-800 bg-slate-900">
        {!data && !error && <p role="status" className="p-6">Loading requests…</p>}
        {data && (
          <>
            <h2 className="p-5 font-semibold">Pending requests ({data.meta.total})</h2>
            {!data.data.length && (
              <p className="px-5 pb-6 text-slate-400">
                {applicant
                  ? 'This request is no longer pending.'
                  : page === 1 ? 'No accounts are waiting for review.' : 'No more requests on this page.'}
              </p>
            )}
            <ul className="divide-y divide-slate-800">
              {data.data.map((person) => (
                <li key={person.id} className="flex flex-wrap items-center justify-between gap-4 p-5 odd:bg-slate-950/40">
                  <div className="min-w-0 [overflow-wrap:anywhere]">
                    <h3 className="font-semibold">{person.name}</h3>
                    <p className="text-sm text-slate-300">{person.email}</p>
                    <time dateTime={person.created_at} className="text-xs text-slate-400">
                      Requested {new Date(person.created_at).toLocaleString()}
                    </time>
                  </div>
                  {choice?.id === person.id ? (
                    <div className="w-full space-y-3 rounded-lg bg-slate-800 p-4">
                      <p role="status" className="text-sm [overflow-wrap:anywhere]">
                        {choice.decision === 'approved'
                          ? 'Grant requester access to ' + person.email + '?'
                          : 'Reject ' + person.email + '? They will remain unable to sign in or reapply with this email.'}
                      </p>
                      <div className="flex flex-wrap gap-2">
                        <button disabled={busy} className={secondary} onClick={() => setChoice(null)}>Cancel</button>
                        <button disabled={busy} className={choice.decision === 'approved' ? approve : reject}
                          onClick={() => void confirmDecision(choice)}>
                          {busy ? 'Saving…' : choice.decision === 'approved' ? 'Confirm approval' : 'Confirm rejection'}
                        </button>
                      </div>
                    </div>
                  ) : (
                    <div role="group" aria-label={'Review ' + person.email} className="flex flex-wrap gap-2">
                      <button className={reject} disabled={busy}
                        onClick={() => setChoice({ id: person.id, decision: 'rejected' })}>Reject</button>
                      <button className={approve} disabled={busy}
                        onClick={() => setChoice({ id: person.id, decision: 'approved' })}>Approve</button>
                    </div>
                  )}
                </li>
              ))}
            </ul>
            {(page > 1 || data.meta.last_page > 1) && (
              <div className="flex flex-wrap items-center justify-between gap-2 p-4">
                <button className={secondary} disabled={busy || page === 1} onClick={() => load(page - 1)}>Previous</button>
                <span className="text-sm">Page {page}</span>
                <button className={secondary} disabled={busy || page >= data.meta.last_page} onClick={() => load(page + 1)}>Next</button>
              </div>
            )}
          </>
        )}
      </div>
    </section>
  )
}
