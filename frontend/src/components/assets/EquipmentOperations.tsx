import { useState, useRef } from 'react'
import { useNavigate } from 'react-router'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import type { Asset } from '../../services/assets'
import {
  actions,
  availableActions,
  type Action,
  type Snapshot,
  type Custody,
  type WorkPage,
} from '../../services/equipment'
import { Feedback } from './AssetUI'
import OperationForm from './OperationForm'

interface Props {
  asset: Asset
  admin: boolean
  refresh: (message?: string) => void
}
export default function EquipmentOperations({ asset, admin, refresh }: Props) {
  const url = '/api/assets/' + asset.id
  const assigned = admin && asset.status === 'assigned'
  const checkWork = !admin && asset.status === 'maintenance'
  const queue = useApiData<WorkPage>(
    checkWork ? '/api/maintenance?state=open&asset_id=' + asset.id : null,
  )
  const allowed = admin || (checkWork && !!queue.data?.data.length)
  const lifecycle = useApiData<{ data: Snapshot }>(
    allowed ? url + '/lifecycle' : null,
  )
  const custody = useApiData<{ data: Custody }>(
    assigned ? url + '/custody' : null,
  )
  const [action, setAction] = useState<Action>()
  const section = useRef<HTMLElement>(null)
  const navigate = useNavigate()
  if (checkWork && !queue.data)
    return <Feedback error={queue.error} retry={queue.retry} />
  if (!allowed) return null
  if (!lifecycle.data)
    return <Feedback error={lifecycle.error} retry={lifecycle.retry} />
  if (assigned && !custody.data)
    return <Feedback error={custody.error} retry={custody.retry} />
  const state = lifecycle.data.data
  const loan = custody.data?.data.assignment ?? null
  const work = state.maintenance
  if (
    state.id !== asset.id ||
    state.status !== asset.status ||
    state.condition !== asset.condition ||
    state.location_id !== asset.location.id ||
    (assigned && (!loan || state.revision !== custody.data?.data.revision)) ||
    (state.status === 'maintenance' &&
      (!work || work.id !== state.maintenance_id))
  ) {
    return (
      <Feedback
        error="Equipment records changed. Reload before continuing."
        retry={() => refresh()}
      />
    )
  }
  function choose(next?: Action) {
    setAction(next)
    requestAnimationFrame(() => {
      section.current?.focus()
      section.current?.scrollIntoView({ block: 'start' })
    })
  }
  function done() {
    if (!admin && action === 'complete') {
      void navigate('/maintenance', {
        replace: true,
        state: { completed: asset.asset_tag },
      })
      return
    }
    refresh('Equipment updated successfully.')
    window.scrollTo(0, 0)
  }
  return (
    <section
      ref={section}
      tabIndex={-1}
      aria-label="Equipment operations"
      className="mt-5 scroll-mt-24 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-sm wrap-anywhere outline-none sm:p-6"
    >
      <h2 className="text-lg font-semibold">
        {asset.status === 'retired' ? 'Retirement' : 'Equipment operations'}
      </h2>
      {state.retired_at && (
        <p className="mt-3 text-slate-300">
          {new Date(state.retired_at).toLocaleDateString()} ·{' '}
          {state.retirement_reason}
        </p>
      )}
      {loan && (
        <div className="mt-4 rounded-xl bg-blue-500/10 p-4">
          <p className="font-medium text-blue-200">
            Issued to {loan.name} · #{loan.user_id}
          </p>
          <p className="mt-1 text-slate-300">
            Since {new Date(loan.assigned_at).toLocaleDateString()} ·{' '}
            {loan.due_on ? 'Due ' + loan.due_on : 'No due date'}
          </p>
        </div>
      )}
      {work && (
        <div className="mt-4 space-y-2 rounded-xl bg-slate-950/60 p-4">
          <p className="font-medium text-amber-300 capitalize">
            {work.kind} #{work.id} · {work.technician.name}
          </p>
          <p className="text-xs text-slate-400">
            Started {new Date(work.started_at).toLocaleString()}
          </p>
          <p className="whitespace-pre-wrap">{work.issue}</p>
          {work.work_performed && (
            <p className="whitespace-pre-wrap text-slate-300">
              Progress · {work.work_performed}
            </p>
          )}
          {admin && (
            <p className="text-slate-400">
              {work.cost == null ? 'Cost pending' : 'PHP ' + work.cost}
              {work.ticket_id ? ' · Ticket #' + work.ticket_id : ''}
            </p>
          )}
        </div>
      )}
      {action ? (
        <OperationForm
          key={action}
          asset={asset}
          admin={admin}
          state={state}
          loan={loan}
          action={action}
          cancel={() => choose()}
          refresh={() => refresh()}
          done={done}
        />
      ) : (
        <div className="mt-4 flex flex-wrap gap-3">
          {availableActions(asset, admin).map((key, i) => (
            <button
              key={key}
              onClick={() => choose(key)}
              className={
                key === 'retirement'
                  ? 'rounded-xl border border-rose-400/40 px-4 py-3 text-rose-300 hover:bg-rose-500/10'
                  : i === 0
                    ? 'ticket-primary'
                    : 'rounded-xl border border-slate-700 px-4 py-3 hover:bg-slate-800'
              }
            >
              {actions[key]}
            </button>
          ))}
        </div>
      )}
    </section>
  )
}
