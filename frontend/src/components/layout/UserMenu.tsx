import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useAuth } from '../../context/AuthContext'
import { roleLabels } from '../../config/navigation'
import type { User } from '../../services/authService'
import Icon from './Icon'

export default function UserMenu({ user }: { user: User }) {
  const { loggingOut, signOut } = useAuth()
  const [open, setOpen] = useState(false)
  const container = useRef<HTMLDivElement>(null)
  const trigger = useRef<HTMLButtonElement>(null)
  const initials = user.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word.charAt(0))
    .join('')
    .toUpperCase()

  useEffect(() => {
    if (!open) return
    function dismiss(event: PointerEvent) {
      if (!container.current?.contains(event.target as Node)) setOpen(false)
    }
    document.addEventListener('pointerdown', dismiss)
    return () => document.removeEventListener('pointerdown', dismiss)
  }, [open])

  return (
    <div
      className="relative"
      ref={container}
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false)
      }}
      onKeyDown={(e) => {
        if (e.key === 'Escape') {
          setOpen(false)
          trigger.current?.focus()
        }
      }}
    >
      <button
        ref={trigger}
        aria-label="Account options"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className="flex items-center gap-3 rounded-xl p-1 text-left hover:bg-slate-800"
      >
        <span className="grid size-10 place-items-center rounded-full bg-blue-500/20 text-sm font-bold text-blue-200">
          {initials || '?'}
        </span>
        <span className="hidden sm:block">
          <span className="block max-w-44 truncate text-sm font-semibold">
            {user.name}
          </span>
          <span className="block text-xs text-slate-400">
            {roleLabels[user.role]}
          </span>
        </span>
        <Icon name="down" />
      </button>
      {open && (
        <div className="absolute right-0 top-full mt-2 max-h-[calc(100dvh-6rem)] overflow-y-auto overscroll-contain w-68 max-w-[88vw] rounded-xl border border-slate-700 bg-slate-900 p-2 text-sm shadow-2xl">
          <div className="mb-1 border-b border-slate-700 p-3 wrap-anywhere">
            <p className="font-semibold">{user.name}</p>
            <p className="text-slate-400">Email hidden</p>
          </div>
          <Link
            to="/account"
            onClick={() => setOpen(false)}
            className="flex gap-3 rounded-lg p-3 hover:bg-slate-800"
          >
            <Icon name="user" />
            My account
          </Link>
          <button
            disabled={loggingOut}
            onClick={() => {
              setOpen(false)
              trigger.current?.focus()
              void signOut()
            }}
            className="flex w-full gap-3 rounded-lg p-3 text-rose-300 hover:bg-rose-500/10 disabled:opacity-60"
          >
            <Icon name="logout" />
            {loggingOut ? 'Signing out…' : 'Sign out'}
          </button>
        </div>
      )}
    </div>
  )
}
