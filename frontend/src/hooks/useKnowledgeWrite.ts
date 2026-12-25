import { useRef, useState } from 'react'
import { KnowledgeError, writeKnowledge } from '../services/knowledge'

export function useKnowledgeWrite() {
  const lock = useRef(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<KnowledgeError>()
  const alert = useRef<HTMLDivElement>(null)
  async function save<T extends { id: number }>(
    url: string,
    method: 'POST' | 'PATCH',
    values: Record<string, unknown>,
    done: (data: T) => void,
  ) {
    if (lock.current) return
    lock.current = true
    setSaving(true)
    setError(undefined)
    try {
      const data = await writeKnowledge<T>(url, method, values)
      if (alert.current?.isConnected) done(data)
    } catch (reason) {
      setError(
        reason instanceof KnowledgeError
          ? reason
          : new KnowledgeError(
              0,
              'Unable to confirm the save. Check your connection and the latest record.',
            ),
      )
      requestAnimationFrame(() => alert.current?.focus())
    } finally {
      lock.current = false
      setSaving(false)
    }
  }
  return {
    saving,
    error,
    alert: (node: HTMLDivElement | null) => {
      alert.current = node
    },
    save,
    clear: () => setError(undefined),
  }
}
