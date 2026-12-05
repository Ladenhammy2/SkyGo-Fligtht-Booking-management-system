/** API entity shapes — mirror apps/api resources (envelope: { data, meta }). */

export interface Paginated<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    request_id?: string;
  };
}

export interface User {
  id: number;
  name: string;
  email: string;
  type: "staff" | "customer";
  status: "active" | "suspended" | "locked" | "invited";
  locale: string | null;
  phone: string | null;
  company_id: number | null;
  branch_id: number | null;
  two_factor_enabled: boolean;
  roles: string[];
  permissions: string[];
  last_login_at: string | null;
  created_at: string | null;
  branch?: { id: number; name: string } | null;
}

export interface Company {
  id: number;
  code: string;
  name: string;
  status: string;
  default_currency?: string | null;
  timezone?: string | null;
}

export interface Branch {
  id: number;
  company_id: number;
  code: string;
  name: string;
  type: string;
  status: string;
}

export interface Role {
  id: number;
  name: string;
  users_count?: number;
  permissions?: string[];
}

export interface StaffInvite {
  id: number;
  email: string;
  role: string;
  status: "pending" | "accepted" | "expired" | "revoked";
  expires_at: string | null;
  accepted_at: string | null;
  invited_by?: { id: number; name: string } | null;
  inviter?: { id: number; name: string } | null;
  created_at: string | null;
}

export interface AuditLog {
  id: number;
  event: string;
  auditable_type: string | null;
  auditable_id: number | null;
  user_id: number | null;
  user?: { id: number; name: string } | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

export interface ApprovalRequest {
  id: number;
  action: string;
  status: "pending" | "approved" | "rejected" | "cancelled";
  payload: Record<string, unknown>;
  company_id: number | null;
  branch_id: number | null;
  requested_by: number | null;
  requester?: { id: number; name: string; email?: string } | null;
  approver?: { id: number; name: string; email?: string } | null;
  resolved_at: string | null;
  resolution_note: string | null;
  created_at: string | null;
}

export interface Me {
  user: User;
  context: { company_id: number | null; branch_id: number | null };
}

export interface ContextOptions {
  companies: Company[];
  branches: Branch[];
  current: { company_id: number | null; branch_id: number | null };
}

export interface AuthTokens {
  token_type: "Bearer";
  access_token: string;
  user: User;
}
