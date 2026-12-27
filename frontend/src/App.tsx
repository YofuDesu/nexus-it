import {
  Link,
  Navigate,
  Route,
  Routes,
  useLocation,
  useNavigate,
} from 'react-router'
import { useAuth } from './context/AuthContext'
import KnowledgeBasePage from './pages/KnowledgeBasePage'
import KnowledgeArticlePage from './pages/KnowledgeArticlePage'
import KnowledgeEditorPage from './pages/KnowledgeEditorPage'
import KnowledgeCategoriesPage from './pages/KnowledgeCategoriesPage'
import MaintenancePage from './pages/MaintenancePage'
import InventoryPage from './pages/InventoryPage'
import AssetDetailsPage from './pages/AssetDetailsPage'
import AssetFormPage from './pages/AssetFormPage'
import LoginPage from './pages/LoginPage'
import RegisterPage from './pages/RegisterPage'
import AppLayout from './layouts/AppLayout'
import ApprovalsPage from './pages/ApprovalsPage'
import ReportsPage from './pages/ReportsPage'
import NotificationsPage from './pages/NotificationsPage'
import AccountPage from './pages/AccountPage'
import TicketsPage from './pages/TicketsPage'
import CreateTicketPage from './pages/CreateTicketPage'
import TicketDetailsPage from './pages/TicketDetailsPage'
import DashboardPage from './pages/DashboardPage'
import {
  GuestRoute,
  ProtectedRoute,
} from './routes/RouteGuards'

function LoginRoute() {
  const { signIn } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  const state = location.state as {
    registeredEmail?: string
  } | null

  const registeredEmail =
    typeof state?.registeredEmail === 'string'
      ? state.registeredEmail
      : ''

  return (
    <LoginPage
      registeredEmail={registeredEmail}
      onLogin={signIn}
      onRegister={() => navigate('/register')}
    />
  )
}

function RegisterRoute() {
  const navigate = useNavigate()

  return (
    <RegisterPage
      onBack={() => navigate('/login')}
      onRegistered={(email) => {
        navigate('/login', {
          replace: true,
          state: {
            registeredEmail: email,
          },
        })
      }}
    />
  )
}

function NotFoundPage() {
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-950 p-6 text-white">
      <h1 className="text-5xl font-bold">404</h1>

      <p className="text-slate-400">
        The requested page could not be found.
      </p>

      <Link
        to="/"
        className="rounded-lg bg-blue-600 px-4 py-2 hover:bg-blue-500"
      >
        Return home
      </Link>
    </main>
  )
}

function App() {
  const { user, loading, error } = useAuth()

  if (loading) {
    return (
      <main className="flex min-h-screen items-center justify-center bg-slate-950 text-slate-400">
        Checking session...
      </main>
    )
  }

  if (!user && error) {
    return (
      <main className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-950 p-6 text-white">
        <p role="alert">{error}</p>

        <button
          type="button"
          onClick={() => window.location.reload()}
          className="rounded-lg bg-blue-600 px-4 py-2 hover:bg-blue-500"
        >
          Try again
        </button>
      </main>
    )
  }

  return (
    <Routes>
      <Route
        path="/"
        element={
          <Navigate
            to={user ? '/dashboard' : '/login'}
            replace
          />
        }
      />

      <Route element={<GuestRoute />}>
        <Route path="/login" element={<LoginRoute />} />
        <Route path="/register" element={<RegisterRoute />} />
      </Route>

      <Route element={<ProtectedRoute />}>
        <Route element={<AppLayout />}>
          <Route path="/dashboard" element={<DashboardPage />} />
          <Route path="/tickets" element={<TicketsPage />} />
          <Route path="/tickets/new" element={
            user?.role === 'requester' ? <CreateTicketPage /> : <Navigate to="/tickets" replace />
          } />
          <Route path="/tickets/:id" element={<TicketDetailsPage />} />
          <Route path="/maintenance" element={
            user?.role === 'administrator' || user?.role === 'technician'
              ? <MaintenancePage key={user.id} /> : <Navigate to="/assets" replace />
          } />
          <Route path="/assets" element={<InventoryPage key={user?.id} />} />
          <Route path="/assets/:id" element={<AssetDetailsPage />} />
          {['/assets/new', '/assets/:id/edit'].map((path) => (
            <Route key={path} path={path} element={
              user?.role === 'administrator' ? <AssetFormPage /> : <Navigate to="/assets" replace />
            } />
          ))}
          <Route path="/knowledge-base" element={<KnowledgeBasePage key={user?.id} />} />
          <Route path="/knowledge-base/:id" element={<KnowledgeArticlePage />} />
          {['/knowledge-base/new', '/knowledge-base/:id/edit'].map((path) => (
            <Route key={path} path={path} element={
              user?.role === 'administrator' || user?.role === 'technician'
                ? <KnowledgeEditorPage /> : <Navigate to="/knowledge-base" replace />
            } />
          ))}
          <Route path="/knowledge-base/categories" element={
            user?.role === 'administrator'
              ? <KnowledgeCategoriesPage /> : <Navigate to="/knowledge-base" replace />
          } />
          <Route path="/account-approvals" element={
            user?.role === 'administrator'
              ? <ApprovalsPage key={user.id} /> : <Navigate to="/dashboard" replace />
          } />
          {['/activity-logs', '/reports'].map((path) => (
            <Route key={path} path={path} element={
              user?.role === 'administrator'
                ? <ReportsPage key={user.id} />
                : <Navigate to="/dashboard" replace />
            } />
          ))}
          <Route path="/notifications" element={<NotificationsPage key={user?.id} />} />
          <Route path="/account" element={<AccountPage />} />
        </Route>
      </Route>

      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  )
}

export default App