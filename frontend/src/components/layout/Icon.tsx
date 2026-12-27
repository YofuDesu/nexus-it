const paths = {
  history: 'M3 12a9 9 0 1 1 2 6M3 5v7h7M12 7v5l3 2',
  reports: 'M3 3v18h18M8 16v-5m5 5V5m5 11V8',
  download: 'M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5',
  bell: 'M18 9a6 6 0 0 0-12 0c0 6-3 6-3 8h18c0-2-3-2-3-8M10 20a2.5 2.5 0 0 0 4 0',
  check: 'M5 12l4 4L19 6',
  message: 'M4 4h16v13H9l-5 4zM8 9h8M8 12h5',
  lock: 'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3M12 14v3',
  asset: 'M3 4h18v13H3z M12 17v3 M8 20h8',
  tools: 'M14 6a5 5 0 0 0-1 5L4 19a2 2 0 0 0 3 3l8-9a5 5 0 0 0 6-6l-3 3-4-4 3-3a5 5 0 0 0-3 3',
  book: 'M12 6C9 4 6 4 2 5v14c4-1 7-1 10 1 3-2 6-2 10-1V5c-4-1-7-1-10 1v14',
  search: 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6',
  grid: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
  ticket: 'M2 5h20v4a3 3 0 0 0 0 6v4H2v-4a3 3 0 0 0 0-6z M15 6v2m0 3v2m0 3v2',
  approve: 'M14 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M2 21a8 7 0 0 1 11-6 M14 18l3 3 5-6',
  user: 'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M4 21a8 7 0 0 1 16 0',
  panel: 'M3 4h18v16H3z M9 4v16',
  menu: 'M3 6h18M3 12h18M3 18h18',
  close: 'M6 6l12 12M6 18 18 6',
  down: 'M6 9l6 6 6-6',
  arrow: 'M4 12h16m-6-6 6 6-6 6',
  logout: 'M10 3H4v18h6m-1-9h12m-5-5 5 5-5 5',
  refresh: 'M20 10a8 8 0 1 0 0 5M20 4v6h-6',
}

export default function Icon({ name }: { name: keyof typeof paths }) {
  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      className="shrink-0"
    >
      <path d={paths[name]} />
    </svg>
  )
}
