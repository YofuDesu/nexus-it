import { useEffect, useRef, useState } from 'react'
import { Outlet, useLocation } from 'react-router'
import { useAuth } from '../context/AuthContext'
import Sidebar from '../components/layout/Sidebar'
import TopNavbar from '../components/layout/TopNavbar'
import './layout.css'

export default function AppLayout() {
  const { user, error, loggingOut } = useAuth()
  const { pathname } = useLocation()
  const [compact, setCompact] = useState(false)
  const drawer = useRef<HTMLDialogElement>(null)
  const main = useRef<HTMLElement>(null)

  useEffect(() => {
    const desktop = window.matchMedia('(min-width: 64rem)')
    function closeDrawer() {
      drawer.current?.close()
    }
    desktop.addEventListener('change', closeDrawer)
    return () => desktop.removeEventListener('change', closeDrawer)
  }, [])

  useEffect(() => {
    drawer.current?.close()
    main.current?.focus()
    window.scrollTo(0, 0)
  }, [pathname])

  if (!user) return null

  return (
    <div className="workspace flex min-h-dvh bg-slate-950 text-slate-100">
      <a
        href="#content"
        className="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:bg-blue-600 focus:p-3"
      >
        Skip to content
      </a>
      <aside
        className={`sticky top-0 hidden h-dvh shrink-0 border-r border-slate-800 lg:block ${compact ? 'w-20' : 'w-64'}`}
      >
        <Sidebar role={user.role} compact={compact} />
      </aside>
      <dialog
        ref={drawer}
        aria-label="Workspace navigation"
        className="m-0 h-dvh max-h-none w-72 max-w-[90vw] bg-slate-900 p-0 backdrop:bg-black/65"
        onClick={(e) => {
          if (e.target === e.currentTarget) e.currentTarget.close()
        }}
      >
        <Sidebar role={user.role} close={() => drawer.current?.close()} />
      </dialog>
      <div className="min-w-0 flex-1">
        <TopNavbar
          user={user}
          compact={compact}
          toggle={() => setCompact(!compact)}
          openDrawer={() => drawer.current?.showModal()}
        />
        <main
          ref={main}
          id="content"
          tabIndex={-1}
          className="mx-auto max-w-7xl p-4 outline-none sm:p-8 lg:p-10"
        >
          {error && (
            <p
              role="alert"
              className="mb-5 rounded-lg bg-rose-500/10 p-4 text-rose-300"
            >
              {error}
            </p>
          )}
          {loggingOut && (
            <p role="status" className="mb-5">
              Signing out…
            </p>
          )}
          <Outlet />
        </main>
      </div>
    </div>
  )
}
