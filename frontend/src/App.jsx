import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { GuestRoute, ProtectedRoute } from '@/components/RouteGuards'
import { AuthProvider } from '@/context/AuthContext'
import AuditLogsPage from '@/pages/AuditLogsPage'
import CampaignsPage from '@/pages/CampaignsPage'
import CopilotPage from '@/pages/CopilotPage'
import LoginPage from '@/pages/LoginPage'
import ParticipantsPage from '@/pages/ParticipantsPage'

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Routes>
          <Route element={<GuestRoute />}>
            <Route path="/login" element={<LoginPage />} />
          </Route>

          <Route element={<ProtectedRoute />}>
            <Route path="/" element={<Navigate to="/copilot" replace />} />
            <Route path="/copilot" element={<CopilotPage />} />
            <Route path="/copilot/:conversationId" element={<CopilotPage />} />
            <Route path="/campaigns" element={<CampaignsPage />} />
            <Route path="/participants" element={<ParticipantsPage />} />
            <Route path="/audit-logs" element={<AuditLogsPage />} />
          </Route>

          <Route path="*" element={<Navigate to="/copilot" replace />} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  )
}
