import { useState } from 'react'
import { useTicketData as useApiData } from '../../hooks/useTicketData'
import type { RecordsPage, RelatedTicket } from '../../services/assetHistory'
import RecordPages from './RecordPages'
import { Feedback } from './AssetUI'
export default function LinkedTicketPicker({ assetId }: { assetId: number }) {
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<RelatedTicket>()
  const { data, error, retry } = useApiData<RecordsPage<RelatedTicket>>(
    '/api/assets/' + assetId + '/tickets?per_page=10&page=' + page,
  )
  return (
    <div>
      <label>
        Linked ticket (optional)
        <select
          className="ticket-input"
          value={selected?.id ?? ''}
          name="ticket_id"
          onChange={(e) =>
            setSelected(data?.data.find((t) => t.id === Number(e.target.value)))
          }
        >
          <option value="">No ticket</option>
          {selected && !data?.data.some((t) => t.id === selected.id) && (
            <option value={selected.id}>
              #{selected.id} · {selected.subject}
            </option>
          )}
          {data?.data.map((t) => (
            <option key={t.id} value={t.id} disabled={t.status === 'closed'}>
              #{t.id} · {t.subject} · {t.status.replaceAll('_', ' ')}
            </option>
          ))}
        </select>
      </label>
      {data ? (
        <RecordPages
          label="Linked ticket choices"
          meta={data.meta}
          change={setPage}
        />
      ) : (
        <Feedback error={error} retry={retry} />
      )}
      <p className="mt-2 text-xs text-slate-400">
        Only linked tickets that are still active can be attached. The
        maintenance reference is permanent.
      </p>
    </div>
  )
}
