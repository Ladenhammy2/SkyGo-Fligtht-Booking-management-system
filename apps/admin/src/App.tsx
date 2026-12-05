import { Route, Routes } from "react-router-dom";
import { AppShell } from "@/components/AppShell";
import { RequireAuth, RequirePermission } from "@/components/guards";
import { TenantProvider } from "@/stores/tenant";
import ApprovalsPage from "@/pages/ApprovalsPage";
import AuditLogsPage from "@/pages/AuditLogsPage";
import DashboardPage from "@/pages/DashboardPage";
import InviteAcceptPage from "@/pages/InviteAcceptPage";
import LoginPage from "@/pages/LoginPage";
import RolesPage from "@/pages/RolesPage";
import TenancyPage from "@/pages/TenancyPage";
import UsersPage from "@/pages/UsersPage";

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/invite/:token" element={<InviteAcceptPage />} />
      <Route
        element={
          <RequireAuth>
            <TenantProvider>
              <AppShell />
            </TenantProvider>
          </RequireAuth>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route
          path="users"
          element={
            <RequirePermission permission="users.view">
              <UsersPage />
            </RequirePermission>
          }
        />
        <Route
          path="roles"
          element={
            <RequirePermission permission="roles.view">
              <RolesPage />
            </RequirePermission>
          }
        />
        <Route
          path="tenancy"
          element={
            <RequirePermission permission="companies.view">
              <TenancyPage />
            </RequirePermission>
          }
        />
        <Route
          path="approvals"
          element={
            <RequirePermission permission="approvals.view">
              <ApprovalsPage />
            </RequirePermission>
          }
        />
        <Route
          path="audit"
          element={
            <RequirePermission permission="audit.view">
              <AuditLogsPage />
            </RequirePermission>
          }
        />
      </Route>
    </Routes>
  );
}
