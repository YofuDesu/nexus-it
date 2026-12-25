import { useRef, useState, type FormEvent } from 'react'
import {
  actions,
  OperationError,
  prepareOperation,
  submitOperation,
  supportsMove,
  type Action,
  type Snapshot,
  type Custody,
} from '../../services/equipment'
import { conditions, type Asset } from '../../services/assets'
import { MoveFields, PersonPicker } from './OperationFields'

interface Props {
  action: Action
  asset: Asset
  admin: boolean
  state: Snapshot
  loan: Custody['assignment']
  cancel: () => void
  refresh: () => void
  done: () => void
}
export default function OperationForm({
  action,
  asset,
  admin,
  state,
  loan,
  cancel,
  refresh,
  done,
}: Props) {
  const [incoming, setIncoming] = useState('')
  const [outcome, setOutcome] = useState('serviced')
  const [failure, setFailure] = useState<OperationError>()
  const [saving, setSaving] = useState(false)
  const lock = useRef(false)
  const feedback = useRef<HTMLDivElement>(null)
  const work = state.maintenance
  const retirement = action === 'retirement' || outcome === 'unrepairable'
  const repair = ['damaged', 'unusable'].includes(incoming)
  const receive = action === 'returns' || action === 'handovers'
  const issue = action === 'assignments' || action === 'handovers'
  const service = ['maintenance', 'update', 'complete'].includes(action)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const form = e.currentTarget
    if (lock.current || failure?.refresh) return
    const fields = new FormData(form)
    try {
      if (
        (issue && !fields.get('user_id')) ||
        ((repair || action === 'maintenance') &&
          !fields.get('technician_id')) ||
        ((action === 'transfers' || fields.has('moving')) &&
          !fields.get('to_location_id'))
      )
        throw new OperationError(
          'Wait for the options to load and select all required values.',
        )
      const request = prepareOperation(action, state, loan, fields, admin)
      const choices = Array.from(form.querySelectorAll('select'))
        .filter((s) => s.value)
        .map((s) => s.selectedOptions[0].textContent)
      const summary = [
        actions[action] + ' · ' + asset.asset_tag,
        asset.name + ' · ' + asset.location.name,
        loan ? 'Current holder: ' + loan.name : '',
        ...choices,
        fields.get('due_on') ? 'Due on ' + fields.get('due_on') : '',
        fields.get('ticket_id') ? 'Ticket #' + fields.get('ticket_id') : '',
        'cost' in request.fields
          ? 'Service cost: ' +
            (request.fields.cost == null
              ? 'Not recorded'
              : 'PHP ' + request.fields.cost)
          : '',
        retirement ? String(fields.get('retirement_reason')) : '',
        retirement ? 'Permanent retirement cannot be undone.' : '',
        'Confirm this operation?',
      ]
      if (!window.confirm(summary.filter(Boolean).join('\n'))) return
      lock.current = true
      setSaving(true)
      setFailure(undefined)
      await submitOperation(request)
      if (form.isConnected) done()
    } catch (error) {
      setFailure(
        error instanceof OperationError
          ? error
          : new OperationError(
              'Save not confirmed. Refresh before retrying.',
              true,
            ),
      )
      requestAnimationFrame(() => feedback.current?.focus())
    } finally {
      lock.current = false
      setSaving(false)
    }
  }
  return (
    <form
      className="mt-5 border-t border-slate-700 pt-5 text-sm"
      onSubmit={submit}
      aria-busy={saving}
    >
      <h3 className="mb-4 text-lg font-semibold">{actions[action]}</h3>
      <fieldset
        disabled={saving || failure?.refresh}
        className="grid min-w-0 gap-4"
      >
        {receive && (
          <label>
            Received condition
            <select
              required
              name="condition_in"
              className="ticket-input capitalize"
              value={incoming}
              onChange={(e) => setIncoming(e.target.value)}
            >
              <option value="">Inspect and select</option>
              {(action === 'returns' ? conditions : conditions.slice(0, 2)).map(
                (c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ),
              )}
            </select>
          </label>
        )}
        {issue && (
          <>
            <PersonPicker id={asset.id} exclude={loan?.user_id} />
            <label>
              Due date (optional, Manila time)
              <input
                className="ticket-input"
                type="date"
                name="due_on"
                min={new Intl.DateTimeFormat('sv-SE', {
                  timeZone: 'Asia/Manila',
                }).format(new Date())}
              />
            </label>
          </>
        )}
        {repair && (
          <p className="text-amber-300">
            This return will open a repair immediately.
          </p>
        )}
        {action === 'maintenance' && (
          <>
            {asset.status === 'shared' && (
              <p className="text-amber-300">
                Starting work will withdraw this device from shared use.
              </p>
            )}
            <label>
              Service type
              <select name="kind" className="ticket-input">
                <option value="repair">Repair</option>
                <option value="preventive">Preventive maintenance</option>
                <option value="inspection">Inspection</option>
              </select>
            </label>
          </>
        )}
        {(repair || action === 'maintenance') && (
          <>
            <PersonPicker id={asset.id} technician />
            <label>
              Issue or service request
              <textarea
                className="ticket-input"
                rows={3}
                name="issue"
                required
                maxLength={5000}
              />
            </label>
          </>
        )}
        {action === 'update' && admin && (
          <PersonPicker
            id={asset.id}
            technician
            optional
            exclude={work?.technician.id}
          />
        )}
        {(action === 'update' || action === 'complete') && (
          <>
            <label>
              {action === 'complete'
                ? 'Final work summary'
                : 'Work performed (replaces existing notes)'}
              <textarea
                className="ticket-input"
                name="work_performed"
                defaultValue={work?.work_performed ?? ''}
                required={
                  !admin || action === 'complete' || !!work?.work_performed
                }
                rows={4}
                maxLength={5000}
              />
            </label>
            {!admin && action === 'complete' && (
              <p className="text-amber-300">
                Completion locks this record and may end your access. If billing
                is pending, save progress and ask an administrator to complete
                it.
              </p>
            )}
          </>
        )}
        {action === 'complete' && (
          <>
            {admin && (
              <label>
                Outcome
                <select
                  className="ticket-input"
                  name="outcome"
                  value={outcome}
                  onChange={(e) => setOutcome(e.target.value)}
                >
                  <option value="serviced">Serviced · return to stock</option>
                  <option value="unrepairable">
                    Unrepairable · retire permanently
                  </option>
                </select>
              </label>
            )}
            {!retirement && (
              <label>
                Final condition
                <select
                  required
                  name="condition"
                  className="ticket-input"
                  defaultValue=""
                >
                  <option value="">Select condition</option>
                  <option value="good">Good</option>
                  <option value="fair">Fair</option>
                </select>
              </label>
            )}
          </>
        )}
        {admin && service && (
          <>
            <label>
              Service cost in PHP (optional)
              <input
                className="ticket-input"
                name="cost"
                inputMode="decimal"
                defaultValue={work?.cost ?? ''}
                pattern="[0-9]{1,10}([.][0-9]{1,2})?"
                title="Use up to ten digits and two decimal places without commas."
              />
            </label>
            {action !== 'complete' && !work?.ticket_id && (
              <label>
                Linked ticket ID (optional, non-closed tickets only)
                <input
                  className="ticket-input"
                  name="ticket_id"
                  inputMode="numeric"
                  pattern="[1-9][0-9]*"
                  maxLength={15}
                />
              </label>
            )}
          </>
        )}
        {action === 'shared-deployments' && (
          <p>
            Make this device available for shared use without an individual
            custodian.
          </p>
        )}
        {action === 'shared-withdrawals' && (
          <p>Return this device to available stock.</p>
        )}
        {supportsMove(action) && (
          <MoveFields
            source={state.location_id}
            required={action === 'transfers'}
          />
        )}
        {retirement && (
          <>
            <label>
              Retirement reason
              <textarea
                className="ticket-input"
                name="retirement_reason"
                rows={3}
                maxLength={255}
                required
              />
            </label>
            <label className="flex items-start gap-3 rounded-lg bg-rose-500/10 p-4 text-rose-200">
              <input
                required
                type="checkbox"
                className="mt-0.5 size-4 shrink-0"
              />
              I understand that retiring {asset.asset_tag} is permanent.
            </label>
          </>
        )}
      </fieldset>
      {failure && (
        <div
          role="alert"
          ref={feedback}
          tabIndex={-1}
          className="mt-4 scroll-mt-24 rounded-lg bg-rose-500/10 p-4 text-rose-200"
        >
          {failure.message}
        </div>
      )}
      <div className="mt-5 flex flex-wrap justify-end gap-4">
        {!failure?.refresh && (
          <button
            type="button"
            disabled={saving}
            className="p-3"
            onClick={cancel}
          >
            Cancel
          </button>
        )}
        {failure?.refresh ? (
          <button type="button" className="ticket-primary" onClick={refresh}>
            Refresh asset
          </button>
        ) : (
          <button
            disabled={saving}
            className={
              retirement
                ? 'rounded-xl bg-rose-700 px-4 py-3 font-semibold text-white'
                : 'ticket-primary'
            }
          >
            {saving
              ? 'Saving…'
              : retirement
                ? 'Confirm retirement'
                : 'Review and confirm'}
          </button>
        )}
      </div>
    </form>
  )
}
