
import { useEffect, useState } from 'react'
import { getHealthStatus } from './services/healthService'

type ConnectionStatus = 'loading' | 'online' | 'offline'

const statusConfig = {
  loading: {
    label: 'Connecting...',
    message: 'Checking backend availability...',
    badge: 'bg-yellow-500/10 text-yellow-400',
    text: 'text-yellow-400',
  },
  online: {
    label: 'API Online',
    message: 'Backend connected successfully',
    badge: 'bg-emerald-500/10 text-emerald-400',
    text: 'text-emerald-400',
  },
  offline: {
    label: 'API Offline',
    message: 'Unable to connect to backend',
    badge: 'bg-red-500/10 text-red-400',
    text: 'text-red-400',
  },
}

function App() {
  const [status, setStatus] =
    useState<ConnectionStatus>('loading')

  useEffect(() => {
    const controller = new AbortController()

    async function checkBackend() {
      try {
        await getHealthStatus(controller.signal)

        if (!controller.signal.aborted) {
          setStatus('online')
        }
      } catch {
        if (!controller.signal.aborted) {
          setStatus('offline')
        }
      }
    }

    void checkBackend()

    return () => controller.abort()
  }, [])

  const currentStatus = statusConfig[status]

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-white">
      <div className="w-full max-w-xl text-center">
        <span
          role="status"
          className={`rounded-full px-4 py-2 text-sm font-medium ${currentStatus.badge}`}
        >
          {currentStatus.label}
        </span>

        <h1 className="mt-6 text-5xl font-bold tracking-tight">
          Nexus <span className="text-blue-500">IT</span>
        </h1>

        <p className="mt-4 text-lg text-slate-400">
          IT Service Desk & Asset Management System
        </p>

        <div className="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-6">
          <p className={`font-medium ${currentStatus.text}`}>
            {currentStatus.message}
          </p>

          <p className="mt-2 text-sm text-slate-400">
            React · TypeScript · Tailwind CSS
          </p>
        </div>

        <p className="mt-8 text-xs text-slate-500">
          Nexus IT — Currently in development
        </p>
      </div>
    </main>
  )
}

export default App
