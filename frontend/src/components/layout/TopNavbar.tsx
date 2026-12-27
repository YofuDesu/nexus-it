import { useLocation } from 'react-router'
import { navigation } from '../../config/navigation'
import type { User } from '../../services/authService'
import Icon from './Icon'
import NotificationBell from '../notifications/NotificationBell'
import UserMenu from './UserMenu'

interface Props {
  user: User
  compact: boolean
  toggle: () => void
  openDrawer: () => void
}

export default function TopNavbar({
  user,
  compact,
  toggle,
  openDrawer,
}: Props) {
  const { pathname } = useLocation()
  const current = navigation(user.role).find((item) =>
    item.to === pathname || (item.to === '/knowledge-base' && pathname.startsWith('/knowledge-base/'))
  )
  const assetTitle =
    pathname === '/assets/new'
      ? 'Register asset'
      : pathname.endsWith('/edit')
        ? 'Edit asset'
        : 'Asset details'
  return (
    <header className="sticky top-0 z-20 flex h-20 items-center justify-between gap-2 border-b border-slate-800 bg-slate-950/95 px-3 backdrop-blur sm:px-7">
      <div className="flex min-w-0 items-center gap-2 text-sm">
        <button
          className="rounded-lg p-3 hover:bg-slate-800 lg:hidden"
          aria-label="Open navigation"
          aria-haspopup="dialog"
          onClick={openDrawer}
        >
          <Icon name="menu" />
        </button>
        <button
          className="hidden rounded-lg p-3 hover:bg-slate-800 lg:block"
          aria-label={compact ? 'Expand sidebar' : 'Collapse sidebar'}
          onClick={toggle}
        >
          <Icon name="panel" />
        </button>
        <span className="hidden text-slate-400 md:inline">Service desk</span>
        <span className="mx-1 hidden text-slate-600 md:inline">/</span>
        <span className="truncate font-medium">
          {current?.label ||
            (pathname === '/tickets/new'
              ? 'Create ticket'
              : pathname.startsWith('/tickets/')
                ? 'Ticket details'
                : pathname.startsWith('/assets/')
                  ? assetTitle
                  : 'Workspace')}
        </span>
      </div>
      <div className="flex shrink-0 items-center gap-1 sm:gap-4">
        <NotificationBell key={user.id + ':' + user.role + ':' + pathname} />
        <UserMenu key={pathname} user={user} />
      </div>
    </header>
  )
}
