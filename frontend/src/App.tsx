function App() {
  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-white">
      <div className="w-full max-w-xl text-center">
        <span className="rounded-full bg-blue-500/10 px-4 py-2 text-sm font-medium text-blue-400">
          System Online
        </span>

        <h1 className="mt-6 text-5xl font-bold tracking-tight">
          Nexus <span className="text-blue-500">IT</span>
        </h1>

        <p className="mt-4 text-lg text-slate-400">
          IT Service Desk & Asset Management System
        </p>

        <div className="mt-8 rounded-xl border border-slate-800 bg-slate-900 p-6">
          <p className="font-medium text-emerald-400">
            Frontend initialized successfully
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
