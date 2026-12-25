import { useRef, useState, type FormEvent } from 'react'
import { useTicketData } from '../../hooks/useTicketData'
import {
  TicketError,
  updateTicket,
  type TicketDetails,
  type TicketUpdate,
  type ManagementOptions,
} from '../../services/tickets'

interface Props {
  admin: boolean
  ticket: TicketDetails
  onSaved: (message: string) => void
  onBusy: (busy: boolean) => void
  refresh: () => void
}

type Action = TicketUpdate['action']
interface Choice {
  label: string
  update: TicketUpdate
}
interface Setting {
  action: Action
  title: string
  current: string
  choices: Choice[]
  locked: string
}

function label(value: string) {
  return value.charAt(0).toUpperCase() + value.slice(1).replaceAll('_', ' ')
}

function settings(
  ticket: TicketDetails,
  options: ManagementOptions,
  admin: boolean,
): Setting[] {
  const technicians: Choice[] = options.technicians
    .filter((person) => person.id !== ticket.technician?.id)
    .map((person) => ({
      label: person.name + ' · #' + person.id,
      update: { action: 'assignment', body: { assigned_to: person.id } },
    }))
  if (ticket.technician) {
    technicians.push({
      label: 'Unassign technician',
      update: { action: 'assignment', body: { assigned_to: null } },
    })
  }

  const rows: Setting[] = [
    {
      action: 'assignment',
      title: 'Technician',
      current: ticket.technician?.name || 'Unassigned',
      choices: options.can_assign ? technicians : [],
      locked: options.can_assign ? 'No technicians available' : 'Locked',
    },
    {
      action: 'status',
      title: 'Status',
      current: label(ticket.status),
      choices: options.statuses
        .filter((status) => {
          if (status === ticket.status) return false
          if (admin)
            return (
              ticket.status === 'resolved' &&
              (status === 'closed' || status === 'in_progress')
            )
          return (
            ticket.status !== 'resolved' &&
            ticket.status !== 'closed' &&
            ['in_progress', 'pending', 'resolved'].includes(status)
          )
        })
        .map((status) => ({
          label: label(status),
          update: { action: 'status', body: { status } },
        })),
      locked: 'No transitions available',
    },
    {
      action: 'priority',
      title: 'Priority',
      current: label(ticket.priority),
      choices: options.priorities
        .filter((priority) => priority !== ticket.priority)
        .map((priority) => ({
          label: label(priority),
          update: { action: 'priority', body: { priority } },
        })),
      locked: 'Locked',
    },
  ]
  return admin ? rows : rows.filter((row) => row.action === 'status')
}

export default function TicketManagement({
  admin,
  ticket,
  onSaved,
  onBusy,
  refresh,
}: Props) {
  const { data, error, retry } = useTicketData<{ data: ManagementOptions }>(
    `/api/tickets/${ticket.id}/management-options`,
  )
  const [editing, setEditing] = useState<Action | null>(null)
  const [selected, setSelected] = useState('')
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const saving = useRef(false)
  const panel = useRef<HTMLElement>(null)

  function edit(action: Action | null) {
    setEditing(action)
    setSelected('')
    setFailure('')
  }

  async function save(event: FormEvent<HTMLFormElement>, choice?: Choice) {
    event.preventDefault()
    if (!choice || saving.current) return
    saving.current = true
    setBusy(true)
    onBusy(true)
    setFailure('')
    try {
      const result = await updateTicket(ticket.id, choice.update)
      if (panel.current) onSaved(result.message || 'Ticket updated.')
    } catch (reason) {
      setFailure(
        reason instanceof TicketError
          ? reason.message
          : 'Unable to confirm the change. Refresh before trying again.',
      )
    } finally {
      saving.current = false
      setBusy(false)
      if (panel.current) onBusy(false)
    }
  }

  return (
    <section
      ref={panel}
      aria-labelledby="management-title"
      className="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6"
    >
      <h2 id="management-title" className="text-lg font-semibold">
        {admin ? 'Manage ticket' : 'Update progress'}
      </h2>
      {error ? (
        <p role="alert" className="mt-3 text-sm text-rose-300">
          {error}{' '}
          <button className="underline" onClick={retry}>
            Retry
          </button>
        </p>
      ) : !data ? (
        <p role="status" className="mt-4 text-slate-400">
          Loading options…
        </p>
      ) : (
        <>
          {ticket.status === 'closed' && (
            <p className="mt-2 text-sm text-slate-400">
              Closed tickets cannot be reassigned or reprioritized.
            </p>
          )}
          {ticket.status === 'resolved' && (
            <p className="mt-2 text-sm text-slate-400">
              {admin
                ? 'Review the resolution before closing or reopening this ticket.'
                : 'Awaiting administrator review.'}
            </p>
          )}
          <div className="mt-4 divide-y divide-slate-800 border-t border-slate-800">
            {settings(ticket, data.data, admin).map((row) => {
              const active = editing === row.action
              const choice = selected
                ? row.choices[Number(selected)]
                : undefined
              const closing =
                choice?.update.action === 'status' &&
                choice.update.body.status === 'closed'
              return (
                <div key={row.action} className="py-4 last:pb-0">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                      <p className="text-xs font-medium tracking-wide text-slate-400">
                        {row.title}
                      </p>
                      <p className="mt-1 font-medium wrap-anywhere">
                        {row.current}
                      </p>
                    </div>
                    {row.choices.length ? (
                      <button
                        type="button"
                        disabled={busy}
                        aria-expanded={active}
                        aria-label={
                          (active ? 'Cancel ' : 'Change ') +
                          row.title.toLowerCase()
                        }
                        onClick={() => edit(active ? null : row.action)}
                        className="rounded-lg border border-slate-700 px-4 py-2.5 text-sm font-medium text-blue-300 hover:bg-slate-800 disabled:opacity-50"
                      >
                        {active
                          ? 'Cancel'
                          : row.action === 'assignment' && !ticket.technician
                            ? 'Assign'
                            : 'Change'}
                      </button>
                    ) : (
                      <span className="text-xs text-slate-400">
                        {row.locked}
                      </span>
                    )}
                  </div>
                  {active && (
                    <form
                      className="mt-4 rounded-xl bg-slate-950/60 p-4"
                      onSubmit={(event) => void save(event, choice)}
                    >
                      <label className="block text-sm text-slate-300">
                        New {row.title.toLowerCase()}
                        <select
                          className="ticket-input"
                          value={selected}
                          required
                          disabled={busy || Boolean(failure)}
                          onChange={(event) => setSelected(event.target.value)}
                        >
                          <option value="" disabled>
                            Select an option
                          </option>
                          {row.choices.map((item, index) => (
                            <option key={index} value={index}>
                              {item.label}
                            </option>
                          ))}
                        </select>
                      </label>
                      {closing && (
                        <p className="mt-3 text-sm text-amber-200">
                          Closing locks assignment, priority and new replies.
                          Check that the issue is resolved.
                        </p>
                      )}
                      {choice?.update.action === 'assignment' &&
                        choice.update.body.assigned_to === null && (
                          <p className="mt-3 text-sm text-amber-200">
                            This removes the assigned technician.
                          </p>
                        )}
                      {failure ? (
                        <p role="alert" className="mt-4 text-sm text-rose-300">
                          {failure}{' '}
                          <button
                            type="button"
                            onClick={refresh}
                            className="underline"
                          >
                            Refresh ticket
                          </button>
                        </p>
                      ) : (
                        <button
                          type="submit"
                          className="ticket-primary mt-4"
                          disabled={busy || !choice}
                        >
                          {busy
                            ? 'Saving…'
                            : closing
                              ? 'Confirm closure'
                              : 'Save ' + row.action}
                        </button>
                      )}
                    </form>
                  )}
                </div>
              )
            })}
          </div>
        </>
      )}
    </section>
  )
}
