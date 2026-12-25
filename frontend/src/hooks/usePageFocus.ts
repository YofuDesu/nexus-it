import { useEffect, useRef } from 'react'

// Keep initial page loads quiet. Move focus only after a requested page arrives.
export function usePageFocus(ready: boolean) {
  const target = useRef<HTMLDivElement>(null)
  const requested = useRef(false)

  useEffect(() => {
    if (!ready || !requested.current || !target.current) return
    requested.current = false
    target.current.focus({ preventScroll: true })
    target.current.scrollIntoView({ block: 'start' })
  }, [ready])

  function requestFocus() {
    requested.current = true
  }

  return { target, requestFocus }
}
