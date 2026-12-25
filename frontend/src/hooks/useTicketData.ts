import { useEffect, useState } from 'react'
import { getTicketData, TicketError } from '../services/tickets'

interface Result<T> {
  url: string
  revision: number
  data?: T
  error?: string
}

// Each response belongs to a specific URL and refresh. Never show the last ticket
// while another ticket or page is loading.
export function useTicketData<T>(url: string | null) {
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState<Result<T>>()
  useEffect(() => {
    if (!url) return
    const controller = new AbortController()
    const { signal } = controller
    getTicketData<T>(url, signal).then(
      (data) => {
        if (!signal.aborted) setResult({ url, revision, data })
      },
      (reason) => {
        if (!signal.aborted)
          setResult({
            url,
            revision,
            error:
              reason instanceof TicketError
                ? reason.message
                : 'Unable to load data. Check your connection and try again.',
          })
      },
    )
    return () => controller.abort()
  }, [url, revision])
  const current =
    result?.url === url && result?.revision === revision ? result : undefined
  return {
    data: current?.data,
    error: current?.error,
    retry: () => setRevision((value) => value + 1),
  }
}
