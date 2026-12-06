import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api, ApiError, getTenantSelection, getToken } from "./client";
import type {
  AdminBooking,
  AncillaryRevenue,
  ApprovalRequest,
  AuditLog,
  BookingTimeline,
  Branch,
  Company,
  Flight,
  FlightAvailability,
  FlightInventory,
  FlightSeat,
  FlightStatus,
  FraudReview,
  GenerateResult,
  Hold,
  InventoryAdjustment,
  NotificationTemplate,
  Paginated,
  Payment,
  PaymentException,
  PrivacyRequest,
  ReconciliationRun,
  RegenPreview,
  Role,
  SeatMapSeat,
  SeatMapTemplate,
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
    queryFn: () =>
      api.get<Paginated<User>>("/users", params as Record<string, string>),
    enabled,
  });
}

export function useUpdateUser() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({
      id,
      ...body
    }: { id: number } & Partial<
      Pick<User, "name" | "phone" | "status" | "branch_id" | "locale">
    >) => api.patch<User>(`/users/${String(id)}`, body),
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
    queryFn: () =>
      api.get<Paginated<StaffInvite>>(
        "/staff-invites",
        params as Record<string, string>,
      ),
    enabled,
  });
}

export function useCreateInvite() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: {
      email: string;
      role: string;
      branch_id?: number | null;
    }) =>
      api.post<{ invite: StaffInvite; invite_url: string } | StaffInvite>(
        "/staff-invites",
        body,
      ),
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
    queryFn: () =>
      api.get<Paginated<AuditLog>>(
        "/audit-logs",
        params as Record<string, string>,
      ),
    enabled,
  });
}

export function useApprovals(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ["approvals", params],
    queryFn: () =>
      api.get<Paginated<ApprovalRequest>>(
        "/approvals",
        params as Record<string, string>,
      ),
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
    }) =>
      api.post<ApprovalRequest>(
        `/approvals/${String(id)}/${action}`,
        reason ? { reason } : {},
      ),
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

/* ---- Phase 2: generic master-data CRUD ---- */

import type { DisplaySettings, MediaFile } from "./types";

export function useDisplaySettings() {
  return useQuery({
    queryKey: ["settings", "display"],
    queryFn: () => api.get<DisplaySettings>("/settings/display"),
    staleTime: 5 * 60 * 1000,
  });
}

export interface CrudListParams {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  [key: string]: string | number | boolean | undefined;
}

export function useResourceList<T>(
  resource: string,
  params: CrudListParams,
  enabled = true,
) {
  return useQuery({
    queryKey: [resource, params],
    queryFn: () => api.get<Paginated<T>>(resource, params),
    enabled,
  });
}

export function useCreateResource<T>(resource: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: Record<string, unknown>) => api.post<T>(resource, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: [resource] }),
  });
}

export function useUpdateResource<T>(resource: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...body }: { id: number } & Record<string, unknown>) =>
      api.patch<T>(`${resource}/${String(id)}`, body),
    onSuccess: () => void qc.invalidateQueries({ queryKey: [resource] }),
  });
}

export function useDeleteResource(resource: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api.delete(`${resource}/${String(id)}`),
    onSuccess: () => void qc.invalidateQueries({ queryKey: [resource] }),
  });
}

/** File upload — multipart, not the JSON body path. */
export function useUploadMedia() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (file: File): Promise<MediaFile> => {
      const form = new FormData();
      form.append("file", file);
      const token = getToken();
      const tenant = getTenantSelection();
      const headers: Record<string, string> = { Accept: "application/json" };
      if (token) headers.Authorization = `Bearer ${token}`;
      if (tenant.company_id !== null)
        headers["X-Company-Id"] = String(tenant.company_id);
      if (tenant.branch_id !== null)
        headers["X-Branch-Id"] = String(tenant.branch_id);

      const res = await fetch("/api/v1/admin/media", {
        method: "POST",
        headers,
        credentials: "include",
        body: form,
      });
      const json = (await res.json()) as {
        data?: MediaFile;
        error?: {
          message?: string;
          details?: { fields?: Record<string, string[]> };
        };
      } | null;
      if (!res.ok || !json?.data) {
        throw new ApiError(
          res.status,
          "upload_failed",
          json?.error?.message ?? "Upload failed.",
          json?.error?.details?.fields,
        );
      }
      void qc.invalidateQueries({ queryKey: ["/admin/media"] });
      return json.data;
    },
  });
}

/** Seat-map template lifecycle actions. */
export function useCloneTemplate() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      api.post<SeatMapTemplate>(
        `/admin/seat-map-templates/${String(id)}/clone`,
        {},
      ),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] }),
  });
}

export function useActivateTemplate() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      api.post<SeatMapTemplate>(
        `/admin/seat-map-templates/${String(id)}/activate`,
        {},
      ),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] }),
  });
}

export function useSaveTemplateSeats(id: number | undefined) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (seats: SeatMapSeat[]) =>
      api.put<SeatMapTemplate>(
        `/admin/seat-map-templates/${String(id)}/seats`,
        { seats },
      ),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] });
      void qc.invalidateQueries({
        queryKey: ["/admin/seat-map-templates", id],
      });
    },
  });
}

/** Network: schedule generation + flight lifecycle actions. */
export function useGenerateFlights(scheduleId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: { horizon_days?: number; from?: string; to?: string }) =>
      api.post<GenerateResult>(
        `/admin/schedules/${String(scheduleId)}/generate`,
        body,
      ),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/schedules"] });
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
    },
  });
}

export function usePreviewRegenerate(scheduleId: number) {
  return useMutation({
    mutationFn: () =>
      api.post<RegenPreview>(
        `/admin/schedules/${String(scheduleId)}/preview-regenerate`,
        {},
      ),
  });
}

export function useRegenerateSchedule(scheduleId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: () =>
      api.post<GenerateResult>(
        `/admin/schedules/${String(scheduleId)}/regenerate`,
        {},
      ),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/schedules"] });
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
    },
  });
}

export function useGenerateAll() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: { horizon_days?: number }) =>
      api.post<GenerateResult>(`/admin/flights/generate`, body),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] }),
  });
}

export function useUpdateFlightStatus(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: { status: FlightStatus; reason?: string }) =>
      api.post<Flight>(`/admin/flights/${String(flightId)}/status`, body),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
      void qc.invalidateQueries({ queryKey: ["/admin/flights", flightId] });
    },
  });
}

export function usePublishFlight(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: () =>
      api.post<Flight>(`/admin/flights/${String(flightId)}/publish`, {}),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
      void qc.invalidateQueries({ queryKey: ["/admin/flights", flightId] });
    },
  });
}

/* ---------- Phase 5: inventory & holds ---------- */

export function useFlightAvailability(flightId: number) {
  return useQuery({
    queryKey: ["/admin/flights", flightId, "availability"],
    queryFn: () =>
      api.get<FlightAvailability>(
        `/admin/flights/${String(flightId)}/availability`,
      ),
  });
}

export function useFlightHolds(flightId: number) {
  return useQuery({
    queryKey: ["/admin/flights", flightId, "holds"],
    queryFn: () =>
      api
        .get<Paginated<Hold>>(`/admin/flights/${String(flightId)}/holds`)
        .then((r) => r.data),
  });
}

export function useConfirmHold() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (holdId: number) =>
      api.post<Hold>(`/admin/holds/${String(holdId)}/confirm`, {}),
    onSuccess: (_r, holdId) => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
      void qc.invalidateQueries({ queryKey: ["/admin/holds", holdId] });
    },
  });
}

export function useReleaseHold() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (holdId: number) =>
      api.post<Hold>(`/admin/holds/${String(holdId)}/release`, {}),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
    },
  });
}

export function usePaymentReceived() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (holdId: number) =>
      api.post<{ fulfilled: boolean; status: string }>(
        `/admin/holds/${String(holdId)}/payment-received`,
        {},
      ),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
      void qc.invalidateQueries({ queryKey: ["/admin/payment-exceptions"] });
    },
  });
}

export function useAdjustInventory(inventoryId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: {
      delta: number;
      reason: string;
      overbooking?: boolean;
    }) =>
      api.patch<FlightInventory>(
        `/admin/flight-inventory/${String(inventoryId)}/adjust`,
        body,
      ),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/flights"] });
    },
  });
}

export function useInventoryAdjustments(inventoryId: number | null) {
  return useQuery({
    queryKey: ["/admin/flight-inventory", inventoryId, "adjustments"],
    queryFn: () =>
      api.get<InventoryAdjustment[]>(
        `/admin/flight-inventory/${String(inventoryId ?? 0)}/adjustments`,
      ),
    enabled: inventoryId !== null,
  });
}

export function useToggleSeatBlock(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (seatId: number) =>
      api.post<FlightSeat>(
        `/admin/flight-seats/${String(seatId)}/toggle-block`,
        {},
      ),
    onSuccess: () => {
      void qc.invalidateQueries({
        queryKey: ["/admin/flights", flightId, "seats"],
      });
      void qc.invalidateQueries({
        queryKey: ["/admin/flights", flightId, "availability"],
      });
    },
  });
}

export function usePaymentExceptions(status?: string, page = 1) {
  return useQuery({
    queryKey: ["/admin/payment-exceptions", status, page],
    queryFn: () =>
      api.get<Paginated<PaymentException>>("/admin/payment-exceptions", {
        ...(status ? { status } : {}),
        page: String(page),
        per_page: "25",
      }),
  });
}

export function useResolvePaymentException() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: {
      id: number;
      resolution: string;
      status?: "resolved" | "dismissed";
    }) =>
      api.post<unknown>(`/admin/payment-exceptions/${String(v.id)}/resolve`, {
        resolution: v.resolution,
        status: v.status ?? "resolved",
      }),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/payment-exceptions"] }),
  });
}

export function usePrivacyRequests(status?: string, page = 1) {
  return useQuery({
    queryKey: ["/admin/privacy-requests", status, page],
    queryFn: () =>
      api.get<Paginated<PrivacyRequest>>("/admin/privacy-requests", {
        ...(status ? { status } : {}),
        page: String(page),
        per_page: "25",
      }),
  });
}

export function useUpdatePrivacyRequest() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; status: string; note?: string }) =>
      api.patch<unknown>(`/admin/privacy-requests/${String(v.id)}`, {
        status: v.status,
        ...(v.note !== undefined ? { note: v.note } : {}),
      }),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/privacy-requests"] }),
  });
}

/** Phase 6 — bulk fare upsert (staged via maker-checker → 202). */
export function useBulkFares() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) =>
      api.post<unknown>("/admin/fares/bulk", payload),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/fares"] });
      void qc.invalidateQueries({ queryKey: ["/admin/approvals"] });
    },
  });
}

// --- Phase 9: payments / finance / notifications ------------------------------

export function usePayments(
  params: ListParams & { provider?: string; q?: string },
) {
  return useQuery({
    queryKey: ["/admin/payments", params],
    queryFn: () =>
      api.get<Paginated<Payment>>(
        "/admin/payments",
        params as Record<string, string>,
      ),
  });
}

export function usePayment(id: number | null) {
  return useQuery({
    queryKey: ["/admin/payments", id],
    queryFn: () =>
      api.get<Payment>(`/admin/payments/${String(id)}`),
    enabled: id !== null,
  });
}

export function useCaptureOffline() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { booking_id: number; note?: string }) =>
      api.post<unknown>(`/admin/bookings/${String(v.booking_id)}/payments/offline`, {
        note: v.note,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/payments"] });
      void qc.invalidateQueries({ queryKey: ["/admin/bookings"] });
      void qc.invalidateQueries({ queryKey: ["/admin/approvals"] });
    },
  });
}

export function useRefundPayment() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; reason?: string }) =>
      api.post<unknown>(`/admin/payments/${String(v.id)}/refund`, { reason: v.reason }),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/payments"] }),
  });
}

export function useFraudQueue(status = "open", page = 1) {
  return useQuery({
    queryKey: ["/admin/fraud", status, page],
    queryFn: () =>
      api.get<Paginated<FraudReview>>("/admin/fraud", {
        status,
        page: String(page),
        per_page: "25",
      }),
  });
}

export function useResolveFraud() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; decision: "cleared" | "confirmed" }) =>
      api.post<unknown>(`/admin/fraud/${String(v.id)}/resolve`, {
        decision: v.decision,
      }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ["/admin/fraud"] }),
  });
}

export function useReconRuns(page = 1) {
  return useQuery({
    queryKey: ["/admin/reconciliation", page],
    queryFn: () =>
      api.get<Paginated<ReconciliationRun>>("/admin/reconciliation", {
        page: String(page),
        per_page: "25",
      }),
  });
}

export function useRunRecon() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (day?: string) =>
      api.post<unknown>("/admin/reconciliation/run", day ? { day } : {}),
    onSuccess: () =>
      void qc.invalidateQueries({ queryKey: ["/admin/reconciliation"] }),
  });
}

export function useNotificationTemplates(page = 1) {
  return useQuery({
    queryKey: ["/admin/notification-templates", page],
    queryFn: () =>
      api.get<Paginated<NotificationTemplate>>(
        "/admin/notification-templates",
        { page: String(page), per_page: "25" },
      ),
  });
}

export function useSaveTemplate() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: Partial<NotificationTemplate> & { id?: number }) =>
      v.id
        ? api.patch<unknown>(`/admin/notification-templates/${String(v.id)}`, v)
        : api.post<unknown>("/admin/notification-templates", v),
    onSuccess: () =>
      void qc.invalidateQueries({
        queryKey: ["/admin/notification-templates"],
      }),
  });
}

// --- Phase 10: bookings servicing --------------------------------------------

export function useAdminBookings(params: Record<string, string | undefined>) {
  const clean = Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== undefined && v !== ""),
  ) as Record<string, string>;
  return useQuery({
    queryKey: ["/admin/bookings", clean],
    queryFn: () => api.get<Paginated<AdminBooking>>("/admin/bookings", clean),
  });
}

export function useAdminBooking(id: number | null) {
  return useQuery({
    queryKey: ["/admin/bookings", id],
    queryFn: () =>
      api.get<AdminBooking>(`/admin/bookings/${String(id)}`),
    enabled: id !== null,
  });
}

export function useBookingTimeline(id: number | null) {
  return useQuery({
    queryKey: ["/admin/bookings", id, "timeline"],
    queryFn: () =>
      api.get<BookingTimeline>(`/admin/bookings/${String(id)}/timeline`),
    enabled: id !== null,
  });
}

function invalidateBooking(qc: ReturnType<typeof useQueryClient>, id: number) {
  void qc.invalidateQueries({ queryKey: ["/admin/bookings"] });
  void qc.invalidateQueries({ queryKey: ["/admin/bookings", id] });
}

export function useCancelBooking(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { reason?: string }) =>
      api.post<unknown>(`/admin/bookings/${String(id)}/cancel`, v),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

export function useVoidBooking(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: () => api.post<unknown>(`/admin/bookings/${String(id)}/void`, {}),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

export function useRefundBooking(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { amount_minor?: number; reason?: string; method?: string }) =>
      api.post<unknown>(`/admin/bookings/${String(id)}/refund`, v),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

export function useAncillaryVoid(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ line, method }: { line: number; method?: string }) =>
      api.post<unknown>(`/admin/bookings/${String(id)}/ancillaries/${String(line)}/void`, { method }),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

export function useAncillaryRefund(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ line, method }: { line: number; method?: string }) =>
      api.post<unknown>(`/admin/bookings/${String(id)}/ancillaries/${String(line)}/refund`, { method }),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

export function useAncillaryRevenue(
  params: { from?: string; to?: string; branch_id?: number },
  enabled = true,
) {
  return useQuery({
    queryKey: ["/admin/ancillaries/revenue", params],
    queryFn: () => api.get<AncillaryRevenue>("/admin/ancillaries/revenue", params),
    enabled,
  });
}

export function useResendBooking(id: number) {
  return useMutation({
    mutationFn: () => api.post<unknown>(`/admin/bookings/${String(id)}/resend`, {}),
  });
}

export function useAddBookingNote(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { body: string }) =>
      api.post<unknown>(`/admin/bookings/${String(id)}/notes`, v),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ["/admin/bookings", id, "timeline"] });
    },
  });
}

export function useRenamePassenger(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { passenger: number; first_name?: string; last_name?: string; title?: string }) =>
      api.put<unknown>(`/admin/bookings/${String(id)}/passengers/${String(v.passenger)}`, {
        first_name: v.first_name, last_name: v.last_name, title: v.title,
      }),
    onSuccess: () => { invalidateBooking(qc, id); },
  });
}

// --- Phase 12: operations board, disruptions, alerts -------------------------

import type {
  CheckinDesk,
  CheckinSeatCell,
  CheckinSummary,
  CmsContent,
  DashboardKpis,
  DisruptionDetail,
  DisruptionSummary,
  ManifestRow,
  OpsAlert,
  OpsBoard,
  RebookOption,
  ReportData,
  ScanResult,
  SettingRow,
} from "./types";
import { useEffect } from "react";
import { getEcho } from "./echo";

export function useOpsBoard(params: Record<string, string | undefined>) {
  const clean = Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== undefined && v !== ""),
  ) as Record<string, string>;
  return useQuery({
    queryKey: ["/admin/ops/board", clean],
    queryFn: () => api.get<OpsBoard>("/admin/ops/board", clean),
    refetchInterval: 60_000,
  });
}

export function useDisruptions(params: Record<string, string | undefined>) {
  const clean = Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== undefined && v !== ""),
  ) as Record<string, string>;
  return useQuery({
    queryKey: ["/admin/disruptions", clean],
    queryFn: () =>
      api.get<Paginated<DisruptionSummary>>("/admin/disruptions", clean),
  });
}

export function useDisruption(id: number | null) {
  return useQuery({
    queryKey: ["/admin/disruptions", id],
    queryFn: () =>
      api.get<DisruptionDetail>(
        `/admin/disruptions/${String(id)}`,
      ),
    enabled: id !== null,
  });
}

export function useDisruptionOptions(disruptionId: number | null, rowId: number | null) {
  return useQuery({
    queryKey: ["/admin/disruptions", disruptionId, "options", rowId],
    queryFn: () =>
      api.get<RebookOption[]>(
        `/admin/disruptions/${String(disruptionId)}/bookings/${String(rowId)}/options`,
      ),
    enabled: disruptionId !== null && rowId !== null,
  });
}

function invalidateOps(qc: ReturnType<typeof useQueryClient>) {
  void qc.invalidateQueries({ queryKey: ["/admin/ops/board"] });
  void qc.invalidateQueries({ queryKey: ["/admin/disruptions"] });
  void qc.invalidateQueries({ queryKey: ["/admin/alerts"] });
}

export function useSetOpsStatus() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { flight: number; status: string; reason?: string; delay_minutes?: number }) =>
      api.post<unknown>(`/admin/flights/${String(v.flight)}/ops-status`, {
        status: v.status, reason: v.reason, delay_minutes: v.delay_minutes,
      }),
    onSuccess: () => { invalidateOps(qc); },
  });
}

export function useNotifyDisruption() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      api.post<{ notified: number }>(`/admin/disruptions/${String(id)}/notify`, {}),
    onSuccess: () => { invalidateOps(qc); },
  });
}

export function useDisruptionRebook(disruptionId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { row: number; flight_id: number }) =>
      api.post<unknown>(
        `/admin/disruptions/${String(disruptionId)}/bookings/${String(v.row)}/rebook`,
        { flight_id: v.flight_id },
      ),
    onSuccess: () => { invalidateOps(qc); },
  });
}

export function useDisruptionRefund(disruptionId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { row: number; method: "provider" | "voucher" }) =>
      api.post<unknown>(
        `/admin/disruptions/${String(disruptionId)}/bookings/${String(v.row)}/refund`,
        { method: v.method },
      ),
    onSuccess: () => { invalidateOps(qc); },
  });
}

export function useOpsAlerts(params: Record<string, string | undefined>) {
  const clean = Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== undefined && v !== ""),
  ) as Record<string, string>;
  return useQuery({
    queryKey: ["/admin/alerts", clean],
    queryFn: () => api.get<Paginated<OpsAlert>>("/admin/alerts", clean),
  });
}

export function useAckAlert() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      api.post<{ status: string }>(`/admin/alerts/${String(id)}/ack`, {}),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ["/admin/alerts"] }); },
  });
}

/**
 * Live feed — subscribes `private-ops.{companyId}` for the selected tenant
 * and revalidates every ops query on each broadcast. Falls back silently to
 * the 60s board poll when Reverb is unreachable.
 */
export function useOpsChannel() {
  const qc = useQueryClient();
  const companyId = getTenantSelection().company_id;

  useEffect(() => {
    if (companyId === null) return;
    const conn = getEcho();
    if (conn === null) return;
    const channel = conn.private(`ops.${String(companyId)}`);
    const bump = () => { invalidateOps(qc); };
    channel
      .listen("FlightStatusChanged", bump)
      .listen("DisruptionUpdated", bump)
      .listen("AlertRaised", bump);

    return () => {
      conn.leaveChannel(`private-ops.${String(companyId)}`);
    };
  }, [qc, companyId]);
}

// ─── Phase 13 — check-in & boarding (DCS) ──────────────────────────

function invalidateCheckin(qc: ReturnType<typeof useQueryClient>, flightId?: number) {
  if (flightId !== undefined) {
    void qc.invalidateQueries({ queryKey: ["/admin/flights", flightId, "checkin"] });
    void qc.invalidateQueries({ queryKey: ["/admin/flights", flightId, "manifest"] });
  }
  void qc.invalidateQueries({ queryKey: ["checkin"] });
}

export function useCheckinDesk(flightId: number | null) {
  return useQuery({
    queryKey: ["/admin/flights", flightId, "checkin"],
    queryFn: () =>
      api.get<CheckinDesk>(`/admin/flights/${String(flightId)}/checkin`),
    enabled: flightId !== null,
    refetchInterval: 30_000,
  });
}

export function useCheckinGrid(flightId: number | null, segmentId: number | null) {
  return useQuery({
    queryKey: ["checkin", "grid", flightId, segmentId],
    queryFn: () =>
      api.get<CheckinSeatCell[]>(
        `/admin/flights/${String(flightId)}/checkin/grid`,
        segmentId !== null ? { segment: String(segmentId) } : {},
      ),
    enabled: flightId !== null,
  });
}

export function useOpenCheckin(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: () =>
      api.post<unknown>(`/admin/flights/${String(flightId)}/checkin/open`, {}),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useCheckinPax(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: {
      booking_segment_id: number;
      booking_passenger_id: number;
      flight_seat_id?: number;
      baggage_count?: number;
      id_verified?: boolean;
    }) =>
      api.post<{ id: number }>(`/admin/flights/${String(flightId)}/checkin`, v),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useAssignCheckinSeat(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { checkin: number; flight_seat_id: number; reason?: string }) =>
      api.post<unknown>(`/admin/checkins/${String(v.checkin)}/seat`, {
        flight_seat_id: v.flight_seat_id,
        reason: v.reason,
      }),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useCheckinChecklist(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { checkin: number; id_verified?: boolean; bag_added?: boolean; baggage_count?: number }) =>
      api.post<unknown>(`/admin/checkins/${String(v.checkin)}/checklist`, {
        id_verified: v.id_verified,
        bag_added: v.bag_added,
        baggage_count: v.baggage_count,
      }),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

function useCheckinAction(flightId: number, action: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (checkin: number) =>
      api.post<unknown>(`/admin/checkins/${String(checkin)}/${action}`, {}),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useOffloadCheckin(flightId: number) {
  return useCheckinAction(flightId, "offload");
}

export function useNoShowCheckin(flightId: number) {
  return useCheckinAction(flightId, "no-show");
}

export function useIssuePass(flightId: number) {
  return useCheckinAction(flightId, "issue-pass");
}

export function useCompleteCheckin(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (sessionId: number) =>
      api.post<CheckinSummary>(`/admin/checkin-sessions/${String(sessionId)}/complete`, {}),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useGateScan(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { code: string; gate?: string; client_event_id?: string }) =>
      api.post<ScanResult>(`/admin/flights/${String(flightId)}/scan`, v),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useGateScanBatch(flightId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (scans: { code: string; gate?: string; client_event_id?: string }[]) =>
      api.post<ScanResult[]>(`/admin/flights/${String(flightId)}/scan-batch`, { scans }),
    onSuccess: () => { invalidateCheckin(qc, flightId); },
  });
}

export function useManifest(flightId: number | null) {
  return useQuery({
    queryKey: ["/admin/flights", flightId, "manifest"],
    queryFn: () =>
      api.get<{ rows: ManifestRow[]; reconciliation: CheckinSummary }>(
        `/admin/flights/${String(flightId)}/manifest`,
      ),
    enabled: flightId !== null,
  });
}

/**
 * Live desk feed — `private-flight.{id}` carries CheckinUpdated (and the
 * seat feed). Revalidates the desk + manifest on each pulse.
 */
export function useFlightCheckinChannel(flightId: number | null) {
  const qc = useQueryClient();

  useEffect(() => {
    if (flightId === null) return;
    const conn = getEcho();
    if (conn === null) return;
    const channel = conn.private(`flight.${String(flightId)}`);
    const bump = () => { invalidateCheckin(qc, flightId); };
    channel.listen("CheckinUpdated", bump);

    return () => {
      conn.leaveChannel(`private-flight.${String(flightId)}`);
    };
  }, [qc, flightId]);
}

// ─── Phase 14: dashboard, reports, CMS, settings ────────────────────────────

export function useDashboard(enabled = true) {
  return useQuery({
    queryKey: ["/admin/dashboard"],
    queryFn: () => api.get<DashboardKpis>("/admin/dashboard"),
    enabled,
    refetchInterval: 60_000,
  });
}

export function useReportKinds(enabled = true) {
  return useQuery({
    queryKey: ["/admin/reports"],
    queryFn: () => api.get<string[]>("/admin/reports"),
    enabled,
  });
}

export function useReport(
  kind: string | null,
  params: { from?: string; to?: string; branch_id?: number },
  enabled = true,
) {
  const qs = new URLSearchParams(
    (Object.entries(params) as [string, unknown][])
      .filter((e): e is [string, string | number | boolean] =>
        (typeof e[1] === "string" || typeof e[1] === "number" || typeof e[1] === "boolean")
        && String(e[1]) !== "",
      )
      .map(([k, v]) => [k, String(v)]),
  );
  return useQuery({
    queryKey: ["/admin/reports", kind, params],
    queryFn: () =>
      api.get<ReportData>(`/admin/reports/${kind ?? ""}?${qs.toString()}`),
    enabled: enabled && kind !== null,
  });
}

export function useCmsContents(params: ListParams & { type?: string }, enabled = true) {
  return useQuery({
    queryKey: ["/admin/cms-contents", params],
    queryFn: () =>
      api.get<Paginated<CmsContent>>("/admin/cms-contents",
        Object.fromEntries(Object.entries(params).map(([k, v]) => [k, String(v)]))),
    enabled,
  });
}

export function useCmsContent(id: number | null) {
  return useQuery({
    queryKey: ["/admin/cms-contents", id],
    queryFn: () =>
      api.get<CmsContent>(`/admin/cms-contents/${String(id)}`),
    enabled: id !== null,
  });
}

function invalidateCms(qc: ReturnType<typeof useQueryClient>) {
  void qc.invalidateQueries({ queryKey: ["/admin/cms-contents"] });
}

export function useCreateCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      api.post<CmsContent>("/admin/cms-contents", v),
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function useUpdateCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number } & Record<string, unknown>) => {
      const { id, ...body } = v;
      return api.put<CmsContent>(`/admin/cms-contents/${String(id)}`, body);
    },
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function usePublishCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; publish_at?: string; unpublish_at?: string }) => {
      const { id, ...body } = v;
      return api.post<CmsContent>(`/admin/cms-contents/${String(id)}/publish`, body);
    },
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function useUnpublishCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      api.post<CmsContent>(`/admin/cms-contents/${String(id)}/unpublish`, {}),
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function useRevertCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; revision: number }) =>
      api.post<CmsContent>(`/admin/cms-contents/${String(v.id)}/revert/${String(v.revision)}`, {}),
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function useDeleteCms() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api.delete(`/admin/cms-contents/${String(id)}`),
    onSuccess: () => { invalidateCms(qc); },
  });
}

export function useSettings(enabled = true) {
  return useQuery({
    queryKey: ["/admin/settings"],
    queryFn: () => api.get<SettingRow[]>("/admin/settings"),
    enabled,
  });
}

export function usePutSetting() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { key: string; value: unknown; global?: boolean }) =>
      api.put<SettingRow>("/admin/settings", v),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ["/admin/settings"] }); },
  });
}
