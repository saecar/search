import * as React from 'react';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import { AppShell } from '@/components/layout/AppShell';
import { AdminCompaniesPage } from '@/features/admin/AdminCompaniesPage';
import { LoginPage } from '@/features/auth/LoginPage';
import { RegisterPage } from '@/features/auth/RegisterPage';
import { RequireAutomation, RequireRole } from '@/features/auth/RouteGuards';
import { AutomationDashboardPage } from '@/features/automation/AutomationDashboardPage';
import { AutomationDraftsPage } from '@/features/automation/AutomationDraftsPage';
import { AutomationGmailPage } from '@/features/automation/AutomationGmailPage';
import { AutomationImportsPage } from '@/features/automation/AutomationImportsPage';
import { AutomationMatchesPage } from '@/features/automation/AutomationMatchesPage';
import { GoogleCallbackPage } from '@/features/automation/GoogleCallbackPage';
import { MyApplicationsPage } from '@/features/pelamar/MyApplicationsPage';
import { PelamarDashboardPage } from '@/features/pelamar/PelamarDashboardPage';
import { CompanyPortalPage } from '@/features/perusahaan/CompanyPortalPage';
import { CompanyDetailPage } from '@/features/public/CompanyDetailPage';
import { HomePage } from '@/features/public/HomePage';
import { SearchPklPage } from '@/features/public/SearchPklPage';
import {
  ForbiddenPage,
  NotFoundPage,
  SessionExpiredPage,
} from '@/features/system/SystemPages';

export function AppRoutes(): React.ReactElement {
  return (
    <AppShell>
      <Routes>
        <Route path="/" element={<HomePage />} />
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register" element={<RegisterPage />} />
        <Route path="/cari-pkl" element={<SearchPklPage />} />
        <Route path="/perusahaan/:id" element={<CompanyDetailPage />} />

        <Route
          path="/pelamar"
          element={
            <RequireRole roles={['pelamar']}>
              <PelamarDashboardPage />
            </RequireRole>
          }
        />
        <Route
          path="/pelamar/lamaran"
          element={
            <RequireRole roles={['pelamar']}>
              <MyApplicationsPage />
            </RequireRole>
          }
        />

        <Route
          path="/perusahaan"
          element={
            <RequireRole roles={['perusahaan']}>
              <CompanyPortalPage />
            </RequireRole>
          }
        />

        <Route
          path="/admin/perusahaan"
          element={
            <RequireRole roles={['admin']}>
              <AdminCompaniesPage />
            </RequireRole>
          }
        />

        <Route
          path="/automation"
          element={
            <RequireAutomation>
              <AutomationDashboardPage />
            </RequireAutomation>
          }
        />
        <Route
          path="/automation/imports"
          element={
            <RequireAutomation>
              <AutomationImportsPage />
            </RequireAutomation>
          }
        />
        <Route
          path="/automation/matches"
          element={
            <RequireAutomation>
              <AutomationMatchesPage />
            </RequireAutomation>
          }
        />
        <Route
          path="/automation/drafts"
          element={
            <RequireAutomation>
              <AutomationDraftsPage />
            </RequireAutomation>
          }
        />
        <Route
          path="/automation/gmail"
          element={
            <RequireAutomation>
              <AutomationGmailPage />
            </RequireAutomation>
          }
        />
        <Route
          path="/automation/gmail-connected"
          element={
            <RequireAutomation>
              <GoogleCallbackPage />
            </RequireAutomation>
          }
        />

        <Route path="/akses-ditolak" element={<ForbiddenPage />} />
        <Route path="/sesi-berakhir" element={<SessionExpiredPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </AppShell>
  );
}

export function AppRouter(): React.ReactElement {
  return (
    <BrowserRouter>
      <AppRoutes />
    </BrowserRouter>
  );
}
