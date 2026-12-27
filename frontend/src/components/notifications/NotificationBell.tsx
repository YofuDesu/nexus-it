import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useNotifications } from '../../hooks/useNotifications'
import Icon from '../layout/Icon'
import NotificationList, { ReadAll } from './NotificationList'

export default function NotificationBell() {
  const [open, setOpen] = useState(false)
  const box = useRef<HTMLDivElement>(null)
  const button = useRef<HTMLButtonElement>(null)
  const inbox = useNotifications(open ? 'per_page=5' : null)
  const { count, error } = inbox
  useEffect(() => {
    if (!open) return
    function outside(e: Event) {
      if (!box.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('pointerdown', outside)
    document.addEventListener('focusin', outside)
    return () => {
      document.removeEventListener('pointerdown', outside)
      document.removeEventListener('focusin', outside)
    }
  }, [open])
  function close() {
    setOpen(false)
    button.current?.focus()
  }
  return (
    <div
      ref={box}
      className="md:relative"
      onKeyDown={(e) => {
        if (open && e.key === 'Escape') close()
      }}
    >
      <button
        ref={button}
        aria-expanded={open}
        aria-controls={open ? 'recent-notifications' : undefined}
        aria-label={
          'Notifications' +
          (error
            ? ', unavailable'
            : count !== undefined
              ? ', ' + count + ' unread'
              : '')
        }
        onClick={() => setOpen(!open)}
        className={
          'relative grid size-11 place-items-center rounded-xl hover:bg-slate-800 ' +
          (open ? 'bg-slate-800 text-blue-300' : 'text-slate-200')
        }
      >
        <Icon name="bell" />
        {(error || !!count) && (
          <span
            aria-hidden="true"
            className="absolute -right-0.5 top-0 min-w-5 rounded-full bg-blue-600 px-1 text-center text-[11px] font-bold leading-5 text-white ring-2 ring-slate-950"
          >
            {error ? '!' : count && count > 99 ? '99+' : count}
          </span>
        )}
      </button>
      <span role="status" className="sr-only">
        {count !== undefined && count + ' unread notifications'}
      </span>
      {open && (
        <section
          id="recent-notifications"
          aria-label="Recent notifications"
          className="absolute inset-x-2 top-full flex max-h-[calc(100dvh-6rem)] flex-col overflow-hidden rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl md:inset-x-auto md:right-0 md:top-14 md:w-96"
        >
          <div className="flex shrink-0 items-center justify-between border-b border-slate-800 px-3 py-2">
            <h2 className="font-semibold">Notifications</h2>
            <ReadAll inbox={inbox} />
          </div>
          <div className="overflow-y-auto overscroll-contain">
            <NotificationList
              inbox={inbox}
              onOpen={close}
              empty="No notifications yet."
            />
          </div>
          <Link
            to="/notifications"
            onClick={close}
            className="shrink-0 border-t border-slate-800 py-3 text-center text-sm font-semibold text-blue-300 hover:bg-slate-800"
          >
            View all notifications
          </Link>
        </section>
      )}
    </div>
  )
}
