import { Link } from 'react-router'
import { useAuth } from '../context/AuthContext'
import Icon from '../components/layout/Icon'
import TicketList from '../components/TicketList'

export default function DashboardPage() {
  const { user } = useAuth()
  if (!user) return null
  const overview = {
    requester: [
      'Track your support requests and see their latest status.',
      'View my tickets',
    ],
    technician: [
      'Work on requests assigned to you and record their progress.',
      'View assigned tickets',
    ],
    administrator: [
      'Set priorities, assign technicians and review resolutions.',
      'View all tickets',
    ],
  }[user.role]

  return (
    <>
      <section className="welcome relative isolate overflow-hidden rounded-2xl border border-blue-400/20 p-6 sm:p-9">
        <svg
          className="absolute top-1/2 right-0 -z-10 hidden w-[38%] max-w-96 -translate-y-1/2 md:block"
          viewBox="0 0 360 250"
          aria-hidden="true"
          fill="none"
        >
          <defs>
            <linearGradient id="face" x2="1" y2="1">
              <stop stopColor="#68cbff" />
              <stop offset="1" stopColor="#3153ed" />
            </linearGradient>
            <pattern
              id="dots"
              width="15"
              height="15"
              patternUnits="userSpaceOnUse"
            >
              <circle cx="3" cy="3" r="1" fill="#94caff" opacity=".32" />
            </pattern>
          </defs>
          <path fill="url(#dots)" d="M0 0h360v250H0z" />
          <g transform="rotate(-14 180 125)">
            <rect
              x="77"
              y="93"
              width="196"
              height="114"
              rx="18"
              fill="#142d6c"
              stroke="#426fe6"
            />
            <rect
              x="87"
              y="75"
              width="196"
              height="114"
              rx="18"
              fill="#2353bd"
              stroke="#78a9ff"
            />
            <path
              d="M112 53h165q16 0 16 16v24a16 16 0 0 0 0 32v24q0 17-16 17H112q-16 0-16-17v-24a16 16 0 0 0 0-32V69q0-16 16-16Z"
              fill="url(#face)"
              stroke="#9fdfff"
            />
            <path
              d="M241 55v109"
              stroke="white"
              strokeDasharray="6 6"
              opacity=".65"
              strokeWidth="2"
            />
            <path
              d="M140 96h71m-71 20h42"
              stroke="white"
              strokeWidth="8"
              strokeLinecap="round"
            />
          </g>
        </svg>
        <div className="md:w-3/5">
          <p className="text-xs font-semibold tracking-[.16em] text-blue-300 uppercase">
            Nexus IT · Service desk
          </p>
          <h1 className="mt-3 text-3xl font-semibold tracking-tight wrap-anywhere sm:text-4xl">
            Welcome, {user.name.trim().split(/\s+/)[0]}
          </h1>
          <p className="mt-3 text-sm text-slate-300 sm:text-base">
            {overview[0]}
          </p>
          <Link
            to="/tickets"
            className="mt-6 inline-flex items-center gap-3 rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-500"
          >
            {overview[1]}
            <Icon name="arrow" />
          </Link>
        </div>
      </section>
      <div className="mt-9">
        <TicketList recent />
      </div>
    </>
  )
}
