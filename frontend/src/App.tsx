import React from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth } from './context/AuthContext';
import { Layout } from './components/Layout';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { OrganizationsPage } from './pages/OrganizationsPage';
import { OrganizationDetailPage } from './pages/OrganizationDetailPage';
import { AgentsPage } from './pages/AgentsPage';
import { PackagesBillingPage } from './pages/PackagesBillingPage';
import { FinancePage } from './pages/FinancePage';
import { CampaignsPage } from './pages/CampaignsPage';
import { CampaignDetailPage } from './pages/CampaignDetailPage';
import { SettingsSecurityPage } from './pages/SettingsSecurityPage';
import { AuditLogsPage } from './pages/AuditLogsPage';

function ProtectedRoute({
  children,
  permission,
}: {
  children: React.ReactNode;
  permission?: string;
}) {
  const { user, loading, hasPermission } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen bg-slate-950 flex items-center justify-center text-sm text-slate-400">
        Verifying session...
      </div>
    );
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (permission && !hasPermission(permission)) {
    return (
      <div className="rounded-xl border border-rose-500/40 bg-rose-500/10 p-6 text-sm text-rose-200">
        Forbidden: your role (<strong>{user.role_label}</strong>) does not have{' '}
        <code>{permission}</code> permission.
      </div>
    );
  }

  return <>{children}</>;
}

export function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route
            path="/"
            element={
              <ProtectedRoute>
                <Layout />
              </ProtectedRoute>
            }
          >
            <Route
              index
              element={
                <ProtectedRoute permission="dashboard.view">
                  <DashboardPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="organizations"
              element={
                <ProtectedRoute permission="organizations.view">
                  <OrganizationsPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="organizations/:id"
              element={
                <ProtectedRoute permission="organizations.view">
                  <OrganizationDetailPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="agents"
              element={
                <ProtectedRoute permission="agents.view">
                  <AgentsPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="packages"
              element={
                <ProtectedRoute permission="packages.view">
                  <PackagesBillingPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="finance"
              element={
                <ProtectedRoute permission="finance.view">
                  <FinancePage />
                </ProtectedRoute>
              }
            />
            <Route
              path="campaigns"
              element={
                <ProtectedRoute permission="campaigns.view">
                  <CampaignsPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="campaigns/:id"
              element={
                <ProtectedRoute permission="campaigns.view">
                  <CampaignDetailPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="audit-logs"
              element={
                <ProtectedRoute permission="audit_logs.view">
                  <AuditLogsPage />
                </ProtectedRoute>
              }
            />
            <Route path="security" element={<SettingsSecurityPage />} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  );
}

export default App;
