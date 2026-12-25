import AssetRecords from '../components/assets/AssetRecords'
import { useState } from 'react'
import EquipmentOperations from '../components/assets/EquipmentOperations'
import { Link, useLocation, useParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { assetUrl, type Asset } from '../services/assets'
import { Badge, Feedback, Panel } from '../components/assets/AssetUI'

function Item({ label, value }: { label: string; value?: string | null }) {
  return (
    <dl className="min-w-0 wrap-anywhere">
      <dt className="text-slate-400">{label}</dt>
      <dd className="mt-1 font-medium">{value || 'Not recorded'}</dd>
    </dl>
  )
}
export default function AssetDetailsPage() {
  const { id } = useParams()
  const { search, state } = useLocation()
  const { user } = useAuth()
  const admin = user?.role === 'administrator'
  const url = assetUrl(id)
  const { data, error, retry } = useApiData<{ data: Asset }>(url)
  const [notice, setNotice] = useState<{ id?: string; message: string }>()
  const a = data?.data
  function refresh(message = '') {
    setNotice({ id, message })
    retry()
  }
  return (
    <>
      <Link to={'/assets' + search} className="text-sm text-blue-300">
        ← Back to inventory
      </Link>
      {!url ? (
        <p role="alert">Invalid asset ID.</p>
      ) : !a ? (
        <Feedback error={error} retry={retry} />
      ) : (
        <>
          {notice && notice.id === id
            ? notice.message && (
                <p role="status" className="mt-4 text-emerald-300">
                  {notice.message}
                </p>
              )
            : state?.saved && (
                <p role="status" className="mt-4 text-emerald-300">
                  Asset saved successfully.
                </p>
              )}
          <div className="mt-6 flex flex-wrap items-center justify-between gap-4">
            <div className="min-w-0 wrap-anywhere">
              <div className="flex flex-wrap items-center gap-3">
                <span className="font-mono text-sm text-blue-300">
                  {a.asset_tag}
                </span>
                <Badge status={a.status} />
              </div>
              <h1 className="mt-3 text-3xl font-bold">{a.name}</h1>
            </div>
            {admin &&
              (a.status === 'retired' ? (
                <p className="text-slate-400">
                  Retired equipment is read-only.
                </p>
              ) : (
                <Link
                  className="ticket-primary"
                  to={'/assets/' + id + '/edit' + search}
                >
                  Edit asset
                </Link>
              ))}
          </div>
          {(admin || user?.role === 'technician') && (
            <EquipmentOperations
              key={a.id}
              asset={a}
              admin={admin}
              refresh={refresh}
            />
          )}
          <Panel title="Equipment details">
            <Item label="Category" value={a.category.name} />
            <Item
              label="Condition"
              value={a.condition[0].toUpperCase() + a.condition.slice(1)}
            />
            <Item label="Manufacturer" value={a.manufacturer} />
            <Item label="Model" value={a.model} />
            <Item
              label="Location"
              value={a.location.name + ' · ' + a.location.code}
            />
            {admin && <Item label="Serial number" value={a.serial_number} />}
          </Panel>
          {admin && (
            <Panel title="Purchase and warranty">
              <Item
                label="Purchase cost"
                value={
                  a.purchase_cost != null
                    ? new Intl.NumberFormat('en-PH', {
                        style: 'currency',
                        currency: 'PHP',
                      }).format(Number(a.purchase_cost))
                    : null
                }
              />
              <Item label="Purchased on" value={a.purchased_on} />
              <Item label="Warranty expires" value={a.warranty_expires_on} />
              <Item
                label="Last updated"
                value={a.updated_at && new Date(a.updated_at).toLocaleString()}
              />
            </Panel>
          )}
          {user && (
            <AssetRecords key={`${a.id}-${user.id}-${user.role}`} id={a.id} role={user.role} />
          )}
        </>
      )}
    </>
  )
}
