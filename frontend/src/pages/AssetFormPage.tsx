import { useRef, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import {
  assetUrl,
  changes,
  saveAsset,
  SaveError,
  type Asset,
  type Options,
} from '../services/assets'
import { Panel, Feedback } from '../components/assets/AssetUI'

export default function AssetFormPage() {
  const { id } = useParams()
  const { search } = useLocation()
  const url = assetUrl(id)
  const record = useApiData<{ data: Asset }>(url)
  const asset = record.data?.data
  const options = useApiData<{ data: Options }>(
    !id || (asset && asset.status !== 'retired') ? '/api/assets/options' : null,
  )
  const back = (id ? '/assets/' + id : '/assets') + search
  return (
    <>
      <Link to={back} className="text-sm text-blue-300">
        ← {id ? 'Back to asset' : 'Back to inventory'}
      </Link>
      <h1 className="mt-5 text-3xl font-bold">
        {id ? 'Edit asset' : 'Register asset'}
      </h1>
      {id && !url ? (
        <p role="alert">Invalid asset ID.</p>
      ) : id && !asset ? (
        <Feedback error={record.error} retry={record.retry} />
      ) : asset?.status === 'retired' ? (
        <p role="alert">Retired equipment is read-only.</p>
      ) : !options.data ? (
        <Feedback error={options.error} retry={options.retry} />
      ) : (
        <AssetForm
          key={id || 'new'}
          asset={asset}
          options={options.data.data}
          back={back}
        />
      )}
    </>
  )
}

function AssetForm({
  asset,
  options,
  back,
}: {
  asset?: Asset
  options: Options
  back: string
}) {
  const navigate = useNavigate()
  const { search } = useLocation()
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<SaveError>()
  const pending = useRef(false)
  const alert = useRef<HTMLParagraphElement>(null)
  const { categories, locations } = options
  if (!asset && (!categories.length || !locations.length))
    return (
      <p role="alert" className="mt-4 text-amber-300">
        Registration requires an active category and location.
      </p>
    )

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (pending.current) return
    const form = event.currentTarget
    const values = changes(new FormData(form), asset)
    pending.current = true
    setSaving(true)
    setError(undefined)
    try {
      if (!Object.keys(values).length)
        throw new SaveError('No changes to save.')
      const id = await saveAsset(values, asset?.id)
      if (form.isConnected)
        void navigate('/assets/' + id + search, {
          replace: true,
          state: { saved: true },
        })
    } catch (reason) {
      setError(
        reason instanceof SaveError
          ? reason
          : new SaveError(
              'Unable to confirm the save. Check your connection and inventory before retrying.',
            ),
      )
      requestAnimationFrame(() => {
        const invalid = form.querySelector<HTMLElement>('[aria-invalid="true"]')
        ;(invalid || alert.current)?.focus()
      })
    } finally {
      pending.current = false
      setSaving(false)
    }
  }

  function field(
    key: string,
    label: string,
    value?: string | null,
    limit?: number,
    optional = false,
    items?: [string, string][],
  ) {
    const issue = error?.fields[key]?.[0]
    const props = {
      name: key,
      id: key,
      required: !optional,
      defaultValue: value ?? '',
      className: 'ticket-input',
      'aria-invalid': !!issue,
      'aria-describedby': issue ? key + '-error' : undefined,
    }
    const date = key.endsWith('_on')
    const price = key === 'purchase_cost'
    return (
      <div className="min-w-0">
        <label htmlFor={key}>
          {label}
          {optional && <span className="text-slate-400"> (optional)</span>}
        </label>
        {items ? (
          <select {...props}>
            <option disabled value="">
              Select {label.toLowerCase()}
            </option>
            {items.map(([id, text]) => (
              <option key={id} value={id}>
                {text}
              </option>
            ))}
          </select>
        ) : (
          <input
            {...props}
            type={date ? 'date' : 'text'}
            maxLength={limit}
            min={date ? '1000-01-01' : undefined}
            max={date ? '9999-12-31' : undefined}
            inputMode={price ? 'decimal' : undefined}
            pattern={
              price
                ? '[0-9]{1,10}([.][0-9]{1,2})?'
                : optional
                  ? undefined
                  : '.*\\S.*'
            }
            title={
              price
                ? 'Enter up to 10 digits and two decimal places without commas.'
                : undefined
            }
          />
        )}
        {issue && (
          <p className="mt-1 text-rose-300" id={key + '-error'}>
            {issue}
          </p>
        )}
      </div>
    )
  }
  const categoryItems: [string, string][] = categories.map((c) => [
    String(c.id),
    c.name,
  ])
  if (asset && !categories.some((c) => c.id === asset.category.id))
    categoryItems.unshift([
      String(asset.category.id),
      asset.category.name + ' (inactive)',
    ])
  return (
    <form onSubmit={submit} aria-busy={saving}>
      <p className="mt-2 text-sm text-slate-400 wrap-anywhere">
        {asset
          ? asset.asset_tag +
            ' · Location and condition are managed separately.'
          : 'New equipment starts as available. Asset tags are permanent.'}
      </p>
      <fieldset disabled={saving} className="min-w-0">
        <Panel title="Equipment">
          {!asset && field('asset_tag', 'Asset tag', null, 50)}
          {field('name', 'Asset name', asset?.name, 150)}
          {field(
            'category_id',
            'Category',
            asset?.category.id.toString(),
            undefined,
            false,
            categoryItems,
          )}
          {field('manufacturer', 'Manufacturer', asset?.manufacturer, 100)}
          {field('model', 'Model', asset?.model, 120)}
          {field(
            'serial_number',
            'Serial number',
            asset?.serial_number,
            100,
            true,
          )}
          {!asset && (
            <>
              {field(
                'location_id',
                'Location',
                null,
                undefined,
                false,
                locations.map((l) => [
                  String(l.id),
                  [l.site, l.name, l.code].filter(Boolean).join(' · '),
                ]),
              )}
              {field('condition', 'Condition', 'good', undefined, false, [
                ['good', 'Good'],
                ['fair', 'Fair'],
              ])}
            </>
          )}
        </Panel>
        <Panel title="Purchase and warranty">
          {field(
            'purchase_cost',
            'Purchase cost (PHP)',
            asset?.purchase_cost,
            13,
            true,
          )}
          {field(
            'purchased_on',
            'Purchased on',
            asset?.purchased_on,
            undefined,
            true,
          )}
          {field(
            'warranty_expires_on',
            'Warranty expires',
            asset?.warranty_expires_on,
            undefined,
            true,
          )}
        </Panel>
        {error && (
          <p
            ref={alert}
            tabIndex={-1}
            role="alert"
            className="mt-5 scroll-mt-24 rounded-xl bg-rose-500/10 p-4 text-rose-300 wrap-anywhere"
          >
            {error.message}
          </p>
        )}
        <div className="mt-6 flex justify-end gap-4">
          <button
            type="button"
            className="p-3 text-sm"
            onClick={() => navigate(back, { replace: true })}
          >
            Cancel
          </button>
          <button className="ticket-primary">
            {saving ? 'Saving…' : asset ? 'Save changes' : 'Register asset'}
          </button>
        </div>
      </fieldset>
    </form>
  )
}
