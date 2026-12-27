import { useEffect, useRef } from 'react'
import { getCurrentUser, type User } from '../services/authService'

// Only announce that the session changed. The server supplies the identity.
export function useSessionGuard(user: User | null) {
  const channel = useRef<BroadcastChannel | null>(null)

  useEffect(() => {
    const bus = typeof BroadcastChannel === 'function'
      ? new BroadcastChannel('nexus-session')
      : null
    channel.current = bus

    function reload() {
      window.location.reload()
    }

    function restore(event: PageTransitionEvent) {
      if (event.persisted) reload()
    }

    let active = true
    let checking = false
    async function verify() {
      if (!user || checking || document.visibilityState !== 'visible') return
      checking = true
      try {
        const current = await getCurrentUser()
        if (active && (current?.id !== user.id || current.role !== user.role)) {
          reload()
        }
      } catch {
        // A temporary network outage does not prove the session ended.
      } finally {
        checking = false
      }
    }

    bus?.addEventListener('message', reload)
    window.addEventListener('pageshow', restore)
    document.addEventListener('visibilitychange', verify)
    return () => {
      active = false
      bus?.close()
      channel.current = null
      window.removeEventListener('pageshow', restore)
      document.removeEventListener('visibilitychange', verify)
    }
  }, [user])

  return () => channel.current?.postMessage('changed')
}
