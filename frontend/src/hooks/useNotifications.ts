import { useEffect, useRef, useState } from 'react'
import { AuthApiError } from '../services/authService'
import {
  getInbox,
  getUnreadCount,
  markRead,
  type InboxPage,
} from '../services/notifications'

const refreshEvent = 'nexus:inbox-changed'

export function refreshNotifications() {
  window.dispatchEvent(new Event(refreshEvent))
}

interface Snapshot {
  query: string | null
  page?: InboxPage
  count?: number
  error?: string
}

function errorText(reason: unknown) {
  return reason instanceof AuthApiError
    ? reason.message
    : 'Unable to reach the inbox. Check your connection.'
}

// A closed bell only fetches the count. Never reuse a result for another filter.
export function useNotifications(query: string | null) {
  const [snapshot, setSnapshot] = useState<Snapshot>()
  const [pending, setPending] = useState<number | 'all'>()
  const [failure, setFailure] = useState<string>()
  const locked = useRef(false)

  useEffect(() => {
    let current: AbortController | undefined
    async function refresh() {
      if (document.hidden) return
      current?.abort()
      current = new AbortController()
      const { signal } = current
      try {
        if (query === null) {
          const result = await getUnreadCount(signal)
          if (!signal.aborted)
            setSnapshot({ query, count: result.unread_count })
        } else {
          const page = await getInbox(query, signal)
          if (!signal.aborted)
            setSnapshot({ query, page, count: page.meta.unread_count })
        }
      } catch (error) {
        if (!signal.aborted) setSnapshot({ query, error: errorText(error) })
      }
    }
    void refresh()
    const timer = window.setInterval(refresh, 30000)
    window.addEventListener(refreshEvent, refresh)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
    return () => {
      current?.abort()
      window.clearInterval(timer)
      window.removeEventListener(refreshEvent, refresh)
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', refresh)
    }
  }, [query])

  function retry() {
    setFailure(undefined)
    refreshNotifications()
  }

  async function read(id: number | 'all') {
    if (locked.current) return
    locked.current = true
    setPending(id)
    setFailure(undefined)
    try {
      await markRead(id)
    } catch (error) {
      setFailure(errorText(error))
    } finally {
      locked.current = false
      setPending(undefined)
      refreshNotifications()
    }
  }

  const result = snapshot?.query === query ? snapshot : undefined
  return {
    page: result?.page,
    count: result?.count,
    error: failure || result?.error,
    pending,
    retry,
    read,
  }
}
