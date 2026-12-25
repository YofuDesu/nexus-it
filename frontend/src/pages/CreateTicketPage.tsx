import { useRef, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import {
  createTicket,
  TicketError,
  type Category,
  type FieldErrors,
} from '../services/tickets'
import { useTicketData } from '../hooks/useTicketData'

export default function CreateTicketPage() {
  const navigate = useNavigate()
  const { state } = useLocation()
  const list = typeof state?.list === 'string' ? state.list : ''
  const categories = useTicketData<{ data: Category[] }>(
    '/api/ticket-categories',
  )
  const [lengths, setLengths] = useState({ subject: 0, description: 0 })
  const [error, setError] = useState('')
  const [fields, setFields] = useState<FieldErrors>({})
  const [busy, setBusy] = useState(false)
  const sending = useRef(false)
  const available = Boolean(categories.data?.data.length)

  function showErrors(errors: FieldErrors, message: string) {
    setFields(errors)
    setError(message)
    requestAnimationFrame(() => {
      form.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
    })
  }

  function edit(field: keyof FieldErrors, value: string) {
    if (field !== 'category_id') {
      setLengths((previous) => ({
        ...previous,
        [field]: Array.from(value.trim()).length,
      }))
    }
    setFields((previous) => ({ ...previous, [field]: undefined }))
    setError('')
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (sending.current || !available) return
    const values = new FormData(event.currentTarget)
    const draft = {
      subject: String(values.get('subject') || '').trim(),
      description: String(values.get('description') || '').trim(),
      category_id: Number(values.get('category_id')),
    }
    setError('')
    setFields({})
    const errors: FieldErrors = {}
    const subjectLength = Array.from(draft.subject).length
    const descriptionLength = Array.from(draft.description).length
    if (subjectLength < 5 || subjectLength > 255) {
      errors.subject = ['Enter a subject between 5 and 255 characters.']
    }
    if (descriptionLength < 10 || descriptionLength > 5000) {
      errors.description = [
        'Enter a description between 10 and 5,000 characters.',
      ]
    }
    if (Object.keys(errors).length) {
      showErrors(errors, 'Check the highlighted fields.')
      return
    }
    sending.current = true
    setBusy(true)
    try {
      const id = await createTicket(draft)
      if (form.current) {
        void navigate('/tickets/' + id, {
          replace: true,
          state: { list, created: true },
        })
      }
    } catch (reason) {
      if (reason instanceof TicketError) {
        showErrors(reason.fields, reason.message)
      } else {
        setError(
          'We could not confirm submission. Check your tickets before trying again.',
        )
      }
    } finally {
      sending.current = false
      setBusy(false)
    }
  }

  const form = useRef<HTMLFormElement>(null)
  return (
    <section className="mx-auto max-w-3xl">
      <Link
        className="text-sm text-blue-300 hover:underline"
        to={{ pathname: '/tickets', search: list }}
      >
        ← Back to tickets
      </Link>
      <h1 className="mt-5 text-3xl font-semibold tracking-tight">
        Create ticket
      </h1>
      <p className="mt-2 text-slate-400">
        Tell IT Support what happened and how it affects your work.
      </p>
      <form
        ref={form}
        id="create-ticket"
        className="mt-7 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-8"
        onSubmit={submit}
      >
        <fieldset
          disabled={busy}
          className="min-w-0 space-y-6 text-sm font-medium"
        >
          <label className="block">
            Subject
            <input
              name="subject"
              onChange={(event) => edit('subject', event.target.value)}
              aria-describedby={
                fields.subject ? 'subject-error' : 'subject-hint'
              }
              required
              placeholder="Office printer is offline"
              className="ticket-input"
              aria-invalid={Boolean(fields.subject)}
            />
            <span
              id="subject-hint"
              className="mt-2 flex flex-wrap justify-between gap-2 text-xs text-slate-400"
            >
              <span>Minimum 5 characters</span>
              <span>{lengths.subject} / 255</span>
            </span>
            {fields.subject && (
              <span id="subject-error" className="mt-2 block text-rose-300">
                {fields.subject[0]}
              </span>
            )}
          </label>
          <div>
            <label className="block">
              Category
              <select
                name="category_id"
                onChange={(event) => edit('category_id', event.target.value)}
                aria-describedby={
                  fields.category_id ? 'category_id-error' : undefined
                }
                className="ticket-input"
                defaultValue=""
                required
                disabled={!available}
                aria-invalid={Boolean(fields.category_id)}
              >
                <option value="" disabled>
                  {!categories.data && !categories.error
                    ? 'Loading categories…'
                    : 'Select a category'}
                </option>
                {categories.data?.data.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
              {fields.category_id && (
                <span
                  id="category_id-error"
                  className="mt-2 block text-rose-300"
                >
                  {fields.category_id[0]}
                </span>
              )}
            </label>
            {(categories.error || (categories.data && !available)) && (
              <p role="alert" className="mt-2 text-amber-200">
                {categories.error ||
                  'No categories are active. Contact your administrator.'}{' '}
                <button
                  type="button"
                  className="underline"
                  onClick={categories.retry}
                >
                  Retry
                </button>
              </p>
            )}
          </div>
          <label className="block">
            Description
            <textarea
              name="description"
              onChange={(event) => edit('description', event.target.value)}
              aria-describedby={
                fields.description ? 'description-error' : 'description-hint'
              }
              rows={6}
              required
              className="ticket-input"
              aria-invalid={Boolean(fields.description)}
              placeholder="Include the device or app, when the issue started, and what you have tried."
            />
            <span
              id="description-hint"
              className="mt-2 flex flex-wrap justify-between gap-2 text-xs text-slate-400"
            >
              <span>Minimum 10 characters</span>
              <span>{lengths.description} / 5000</span>
            </span>
            {fields.description && (
              <span id="description-error" className="mt-2 block text-rose-300">
                {fields.description[0]}
              </span>
            )}
            <span className="mt-2 block font-normal text-slate-400">
              Leave out passwords, access tokens and personal information.
            </span>
          </label>
          {error && (
            <p
              role="alert"
              className="rounded-lg bg-rose-500/10 p-3 text-rose-300"
            >
              {error}
            </p>
          )}
          <div className="flex flex-wrap items-center justify-end gap-4 border-t border-slate-800 pt-5">
            {!busy && (
              <Link
                className="p-2 text-slate-300"
                to={{ pathname: '/tickets', search: list }}
              >
                Cancel
              </Link>
            )}
            <button className="ticket-primary" disabled={!available || busy}>
              {busy ? 'Submitting…' : 'Submit ticket'}
            </button>
          </div>
        </fieldset>
      </form>
    </section>
  )
}
