import { NavLink } from 'react-router'
import { navigation } from '../../config/navigation'
import type { Role } from '../../services/authService'
import Icon from './Icon'

interface Props {
  role: Role
  compact?: boolean
  close?: () => void
}

export default function Sidebar({ role, compact, close }: Props) {
  return (
    <div className="flex h-full flex-col overflow-y-auto bg-slate-900 text-white">
      <div className="flex h-20 shrink-0 items-center gap-3 px-5">
        <svg aria-hidden="true" width="36" height="36" viewBox="0 0 36 36">
          <rect width="36" height="36" rx="11" fill="#2563eb" />
          <path
            d="M9 26V10h3l12 16h3V10"
            stroke="white"
            fill="none"
            strokeWidth="4"
          />
        </svg>
        {!compact && (
          <span className="text-xl font-bold tracking-tight">
            Nexus <span className="text-blue-400">IT</span>
          </span>
        )}
        {close && (
          <button
            className="ml-auto p-3"
            aria-label="Close navigation"
            onClick={close}
          >
            <Icon name="close" />
          </button>
        )}
      </div>
      <nav aria-label="Primary" className="space-y-1.5 px-3 pt-6">
        {!compact && (
          <p className="mb-4 px-3 text-xs font-semibold tracking-widest text-slate-400 uppercase">
            Workspace
          </p>
        )}
        {navigation(role).map(({ to, icon, label }) => (
          <NavLink
            key={to}
            to={to}
            title={label}
            aria-label={label}
            onClick={close}
            className={({ isActive }) =>
              [
                'flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium',
                compact ? 'justify-center' : '',
                isActive
                  ? 'bg-blue-500/15 text-blue-300 ring-1 ring-inset ring-blue-400/25'
                  : 'text-slate-300 hover:bg-slate-800 hover:text-white',
              ].join(' ')
            }
          >
            <Icon name={icon} />
            {!compact && label}
          </NavLink>
        ))}
      </nav>
      {!compact && (
        <p className="mx-6 mt-auto border-t border-slate-800 py-6 text-xs text-slate-400">
          Nexus IT · Service desk
        </p>
      )}
    </div>
  )
}
