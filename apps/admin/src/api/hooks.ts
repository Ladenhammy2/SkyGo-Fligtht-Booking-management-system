import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api } from "./client";
import type {
  ApprovalRequest,
  AuditLog,
  Branch,
  Company,
  Paginated,
  Role,
  StaffInvite,
  User,
} from "./types";

export interface ListParams {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  type?: string;
  role?: string;
  action?: string;
  event?: string;
  auditable_type?: string;
  auditable_id?: string;
  user_id?: number;
  from?: string;
  to?: string;
}

export function useUsers(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ["users", params],
    queryFn: () => api.get<Paginated<User>>("/users", params as Record<string, string>),
    enabled,
  });
}

export function useUpdateUser() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number } & Partial<Pick<User, "name" | "phone" | "status" | "branch_id" | "locale">>) =>
      api.patch<User>(`/users/${String(id)}`, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["users"] }),
  });
}

export function useSyncUserRoles() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, roles }: { id: number; roles: string[] }) =>
      api.put<User>(`/users/${String(id)}/roles`, { roles }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["users"] }),
  });
}

export function useRoleNames() {
  return useQuery({
    queryKey: ["role-names"],
    queryFn: () => api.get<string[]>("/users/roles"),
  });
}

export function useRoles() {
  return useQuery({
    queryKey: ["roles"],
    queryFn: () => api.get<Role[]>("/roles"),
  });
}

export function usePermissions() {
  return useQuery({
    queryKey: ["permissions"],
    queryFn: () => api.get<Record<string, string[]>>("/roles/permissions"),
  });
}

export function useUpdateRolePermissions() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, permissions }: { id: number; permissions: string[] }) =>
      api.put<Role>(`/roles/${String(id)}/permissions`, { permissions }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["roles"] }),
  });
}

export function useStaffInvites(params: ListParams = {}, enabled = true) {
  return useQuery({
    queryKey: ["staff-invites", params],
    queryFn: () => api.get<Paginated<StaffInvite>>("/staff-invites", params as Record<string, string>),
    enabled,
  });
}

export function useCreateInvite() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: { email: string; role: string; branch_id?: number | null }) =>
      api.post<{ invite: StaffInvite; invite_url: string } | StaffInvite>("/staff-invites", body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["staff-invites"] }),
  });
}

export function useRevokeInvite() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api.delete(`/staff-invites/${String(id)}`),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["staff-invites"] }),
  });
}

export function useAuditLogs(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ["audit-logs", params],
    queryFn: () => api.get<Paginated<AuditLog>>("/audit-logs", params as Record<string, string>),
    enabled,
  });
}

export function useApprovals(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ["approvals", params],
    queryFn: () => api.get<Paginated<ApprovalRequest>>("/approvals", params as Record<string, string>),
    enabled,
  });
}

export function useApprovalAction() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({
      id,
      action,
      reason,
    }: {
      id: number;
      action: "approve" | "reject" | "cancel";
      reason?: string;
    }) => api.post<ApprovalRequest>(`/approvals/${String(id)}/${action}`, reason ? { reason } : {}),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["approvals"] }),
  });
}

export function useCompanies(enabled = true) {
  return useQuery({
    queryKey: ["companies"],
    queryFn: () => api.get<Company[] | Paginated<Company>>("/companies"),
    enabled,
  });
}

export function useBranches(enabled = true) {
  return useQuery({
    queryKey: ["branches"],
    queryFn: () => api.get<Branch[] | Paginated<Branch>>("/branches"),
    enabled,
  });
}
