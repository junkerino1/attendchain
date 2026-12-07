/**
 * Typed API service layer for Module 6 (Blockchain Audit, Logging & AI Forensics)
 * and Module 7 (User Management & Parent-Student Linking).
 *
 * Wraps `apiRequest` from `./api`, injects an `X-Request-Id` correlation header on every call,
 * unwraps `StandardApiEnvelope<T>`, and supports inline CSV streaming downloads and
 * Laravel multipart `POST` + `_method=PATCH` profile photo uploads.
 */
import { apiRequest } from './api';

export interface StandardApiEnvelope<T> {
  status: number;
  title: string;
  desc: string;
  ip_addr: string;
  timestamp: string;
  data: T;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export type AiTier = 'fast' | 'deep';

export type AuditVerificationStatus =
  | 'verified'
  | 'tampered'
  | 'unanchored'
  | 'pending'
  | 'failed';

export interface AuditVerificationEntry {
  id: number;
  log_id: number;
  verified_by_user_id: number | null;
  verified_by?: { id: number; name: string; email: string } | null;
  request_id: string | null;
  computed_hash: string | null;
  blockchain_hash: string | null;
  previous_hash_valid: boolean;
  blockchain_match: boolean;
  is_valid: boolean;
  discrepancy_reason: string | null;
  provider: string | null;
  verified_at: string | null;
  created_at: string | null;
}

export interface AuditLogItem {
  id: number;
  user_id: number;
  actor?: {
    id: number;
    name: string;
    email: string;
    role: string | null;
    status: string | null;
  } | null;
  request_id: string | null;
  module: string;
  event_type: string;
  actor_role: string | null;
  action: string;
  action_payload: Record<string, unknown> | unknown[] | null;
  summarize_message: string;
  ip: string;
  ua: string;
  timestamp: string | null;
  payload_hash: string | null;
  previous_hash: string | null;
  blockchain_tx_hash: string | null;
  blockchain_block_index: number | null;
  blockchain_provider: string | null;
  verification_status: AuditVerificationStatus;
  verified_at: string | null;
  ai_provider: string | null;
  ai_summary_status: string | null;
  latest_verification?: AuditVerificationEntry | null;
  verifications?: AuditVerificationEntry[];
  created_at: string | null;
  updated_at: string | null;
}

export interface AuditStatsPayload {
  total_logs: number;
  by_verification_status: Record<string, number>;
  by_module: Record<string, number>;
  by_blockchain_provider: Record<string, number>;
  by_ai_summary_status: Record<string, number>;
  total_verifications: number;
  latest_log_at: string | null;
  active_blockchain_driver: string;
  active_blockchain_provider: string;
  active_ai_driver: string;
  active_ai_provider: string;
  ledger_integrity?: {
    valid?: boolean;
    total_blocks?: number;
    block_count?: number;
    message?: string;
    [key: string]: unknown;
  } | null;
}

export interface ChainHealthPayload {
  driver: 'http' | 'embedded' | string;
  provider: string;
  base_url: string | null;
  allowed_hosts?: string[];
  reachable: boolean;
  status: string;
  error?: string | null;
  node_health?: {
    status?: string;
    block_count?: number;
    blocks?: number;
    total_blocks?: number;
    latest_hash?: string;
    uptime_seconds?: number;
    [key: string]: unknown;
  } | null;
  ledger?: Record<string, unknown> | null;
  db_summary: {
    total_logs: number;
    anchored_logs: number;
    unanchored_logs: number;
    tampered_logs: number;
    pending_logs: number;
    verified_logs: number;
    failed_logs: number;
  };
}

export interface VerifyLogPayload {
  is_valid: boolean;
  verification: AuditVerificationEntry;
  audit_log: AuditLogItem;
}

export interface VerifyChainPayload {
  is_valid: boolean;
  total_logs_checked?: number;
  total_logs?: number;
  verified_logs_count?: number;
  tampered_logs_count?: number;
  unanchored_logs_count?: number;
  discrepancies?: Array<{
    log_id: number;
    reason?: string;
    status?: string;
    [key: string]: unknown;
  }>;
  ledger_integrity?: {
    valid?: boolean;
    message?: string;
    total_blocks?: number;
    [key: string]: unknown;
  };
  [key: string]: unknown;
}

export interface AiHashReference {
  log_id: number;
  timestamp: string | null;
  module: string;
  event_type: string;
  actor_role: string | null;
  verification_status: string;
  payload_hash: string | null;
  blockchain_tx_hash: string | null;
}

export interface AiDigestPayload {
  executive_summary: string;
  attendance_overview: string;
  highlights: string[];
  risk_signals: Array<{
    severity: string;
    title: string;
    detail: string;
    log_ids: number[];
  }>;
  recommendations: string[];
  referenced_hashes: AiHashReference[];
  stats_snapshot: {
    analyzed_count: number;
    total_matching: number;
    by_module: Record<string, number>;
    by_status: Record<string, number>;
    by_event_type: Record<string, number>;
    date_from: string | null;
    date_to: string | null;
  };
  tier: AiTier;
  model_used: string;
  thinking_level: string;
  ai_provider: string;
  fallback_reason: string | null;
  generated_at: string;
}

export interface AiInvestigatePayload {
  scope: 'single_log' | 'chain_scan';
  target_log_id: number | null;
  overall_severity: 'low' | 'medium' | 'high' | 'critical';
  summary: string;
  root_cause_hypotheses: string[];
  anomalies: Array<{
    type: string;
    severity: string;
    description: string;
    log_ids: number[];
    hashes: string[];
  }>;
  affected_chain_segment: Array<{
    log_id: number;
    module: string;
    event_type: string;
    verification_status: string;
    payload_hash: string | null;
    previous_hash: string | null;
    blockchain_tx_hash: string | null;
    chain_link_intact: boolean | null;
  }>;
  remediation_steps: string[];
  tier: AiTier;
  model_used: string;
  thinking_level: string;
  ai_provider: string;
  fallback_reason: string | null;
  generated_at: string;
}

export interface AiAskPayload {
  question: string;
  answer: string;
  confidence: 'high' | 'medium' | 'low';
  citations: Array<AiHashReference & { summary: string }>;
  limitations: string[];
  analyzed_count: number;
  tier: AiTier;
  model_used: string;
  thinking_level: string;
  ai_provider: string;
  fallback_reason: string | null;
  generated_at: string;
}

export interface AuditListFilters {
  module?: string;
  event_type?: string;
  verification_status?: string;
  actor_id?: number;
  date_from?: string;
  date_to?: string;
  search?: string;
  per_page?: number;
  page?: number;
}

export type BackendUserStatus = 'active' | 'pending' | 'suspended';

export interface UserProfileRecord {
  id: number;
  name: string;
  email: string;
  /** Canonical backend role (`faculty_admin`, `tutor`, `student`, `parent`, `guest`). */
  role: string;
  /** Database role (`admin`, `tutor`, `student`, `parent`, or null). */
  raw_role: string | null;
  status: BackendUserStatus | null;
  profile_picture_url: string | null;
  google_linked: boolean;
  has_api_token: boolean;
  last_login_at: string | null;
  created_at: string | null;
  updated_at?: string | null;
  student_profile?: {
    id: number;
    student_number: string;
    cohort_id: number | null;
    intake_code?: string | null;
    programme_code?: string | null;
    programme_name?: string | null;
    faculty_code?: string | null;
    faculty_name?: string | null;
    linked_parents?: Array<{
      id: number;
      name: string;
      email: string;
      status: string | null;
    }>;
  } | null;
  tutor_profile?: {
    id: number;
    staff_number: string;
    faculty_id: number | null;
    faculty_code?: string | null;
    faculty_name?: string | null;
  } | null;
  admin_profile?: {
    id: number;
    staff_number: string;
    faculty_id: number | null;
    faculty_code?: string | null;
    faculty_name?: string | null;
  } | null;
  linked_children?: Array<{
    student_id: number;
    student_number: string;
    name: string;
    email?: string | null;
    cohort_id?: number | null;
    intake_code?: string | null;
    programme_code?: string | null;
    faculty_code?: string | null;
  }>;
}

export interface UserStatsPayload {
  total_users: number;
  by_role: {
    admin: number;
    tutor: number;
    student: number;
    parent: number;
    unassigned?: number;
  };
  by_status: {
    active: number;
    pending: number;
    suspended: number;
  };
  google_linked_count: number;
  api_token_enabled_count: number;
  active_last_7_days_count: number;
  parent_student_links_count: number;
  pending_parent_invitations_count: number;
}

export interface FacultyOption {
  id: number;
  code: string;
  name: string;
}

export interface CohortOption {
  id: number;
  intake_code: string;
  programme_id?: number | null;
  programme_code?: string | null;
  programme_name?: string | null;
  faculty_id?: number | null;
  faculty_code?: string | null;
  label: string;
}

export interface StudentPickerOption {
  id: number;
  user_id: number | null;
  student_number: string;
  name: string;
  email?: string | null;
  cohort_id: number | null;
}

export interface ParentPickerOption {
  id: number;
  name: string;
  email: string;
  status: string;
}

export interface UserProvisioningOptions {
  roles: string[];
  statuses: BackendUserStatus[];
  faculties: FacultyOption[];
  cohorts: CohortOption[];
  students: StudentPickerOption[];
  parents: ParentPickerOption[];
}

export interface BulkStatusResult {
  updated_count: number;
  unchanged_count: number;
  target_status: BackendUserStatus;
  updated_user_ids: number[];
  unchanged_user_ids: number[];
}

export interface RotateTokenPayload {
  user_id: number;
  token_type: string;
  access_token: string;
  token_prefix: string;
  rotated_at: string;
  audit_log_id: number;
}

export interface AdminParentLinkRow {
  parent_user_id: number;
  parent_name?: string;
  parent_email?: string;
  student_id: number;
  student_number: string;
  student_name: string;
  programme_code?: string | null;
  faculty_code?: string | null;
  linked_at: string | null;
}

export interface StudentLinkedParentRow {
  parent_user_id: number;
  name: string;
  email: string;
  status: string | null;
  linked_at: string | null;
}

export interface ParentLinkedStudentRow {
  student_id: number;
  student_number: string;
  name: string;
  email?: string | null;
  cohort_id?: number | null;
  intake_code?: string | null;
  programme_code?: string | null;
  faculty_code?: string | null;
  linked_at: string | null;
}

export interface ParentLinksResponse {
  scope: string;
  total_links?: number;
  links?: AdminParentLinkRow[];
  pending_invitations_count?: number;
  parent_user_id?: number;
  parent_email?: string;
  linked_student_ids?: number[];
  linked_students?: ParentLinkedStudentRow[];
  student_id?: number;
  student_number?: string;
  student_name?: string;
  linked_parents?: StudentLinkedParentRow[];
  invitations?: ParentInvitationItem[];
}

export type ParentInvitationStatus = 'pending' | 'accepted' | 'revoked' | 'expired';

export interface ParentInvitationItem {
  id: number;
  student_id: number;
  student_number: string | null;
  student_name: string | null;
  parent_email: string | null;
  status: ParentInvitationStatus;
  raw_status?: string;
  expires_at: string | null;
  accepted_at: string | null;
  revoked_at: string | null;
  created_at: string | null;
  created_by_user_id?: number | null;
  accepted_by_parent_user_id?: number | null;
}

export interface UserListFilters {
  role?: string;
  status?: string;
  search?: string;
  per_page?: number;
  page?: number;
}

export interface InvitationListFilters {
  status?: ParentInvitationStatus | string;
  student_id?: number;
  parent_email?: string;
  per_page?: number;
  page?: number;
}

function makeRequestId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `req-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

async function callStandard<T>(
  path: string,
  init: RequestInit = {}
): Promise<StandardApiEnvelope<T>> {
  const headers = new Headers(init.headers);
  headers.set('X-Request-Id', makeRequestId());
  if (init.body && !(init.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }
  const response = await apiRequest(path, { ...init, headers });
  const json = (await response.json()) as StandardApiEnvelope<T>;
  return json;
}

function toQuery(params: object): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && String(value).trim() !== '') {
      search.set(key, String(value).trim());
    }
  }
  const qs = search.toString();
  return qs ? `?${qs}` : '';
}

function parseFilename(disposition: string | null, fallback: string): string {
  if (!disposition) return fallback;
  const match = disposition.match(/filename\*?=(?:UTF-8'')?["']?([^"';\n]+)["']?/i);
  return match?.[1] ? decodeURIComponent(match[1]) : fallback;
}

export async function downloadCsv(path: string, fallbackName: string): Promise<void> {
  const response = await apiRequest(path, {
    headers: {
      'X-Request-Id': makeRequestId(),
      Accept: 'text/csv, application/json',
    },
  });
  const filename = parseFilename(response.headers.get('Content-Disposition'), fallbackName);
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  try {
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
  } finally {
    URL.revokeObjectURL(url);
  }
}

/** Normalize `faculty_admin` / `admin` cleanly for display and role comparisons. */
export function normalizeDisplayRole(role: string | null | undefined): 'admin' | 'tutor' | 'student' | 'parent' | 'unknown' {
  const lower = (role ?? '').trim().toLowerCase();
  if (lower === 'admin' || lower === 'faculty_admin') return 'admin';
  if (lower === 'tutor') return 'tutor';
  if (lower === 'student') return 'student';
  if (lower === 'parent') return 'parent';
  return 'unknown';
}

export function formatRoleLabel(role: string | null | undefined): string {
  switch (normalizeDisplayRole(role)) {
    case 'admin':
      return 'Faculty Admin';
    case 'tutor':
      return 'Tutor';
    case 'student':
      return 'Student';
    case 'parent':
      return 'Parent / Guardian';
    default:
      return role || 'Unassigned';
  }
}

export function formatUtcTimestamp(iso: string | null | undefined): string {
  if (!iso) return '—';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return iso;
  return date.toLocaleString('en-MY', {
    year: 'numeric',
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
  });
}

/** Normalize faculty array defensively whether the backend returns a plain list or `{ faculties: [...] }`. */
function normalizeOptions(raw: unknown): UserProvisioningOptions {
  const obj = (raw && typeof raw === 'object' ? raw : {}) as Record<string, unknown>;
  const rawFaculties = obj.faculties;
  const faculties: FacultyOption[] = Array.isArray(rawFaculties)
    ? (rawFaculties as FacultyOption[])
    : rawFaculties && typeof rawFaculties === 'object' && Array.isArray((rawFaculties as Record<string, unknown>).faculties)
      ? ((rawFaculties as Record<string, unknown>).faculties as FacultyOption[])
      : rawFaculties && typeof rawFaculties === 'object' && Array.isArray((rawFaculties as Record<string, unknown>).items)
        ? ((rawFaculties as Record<string, unknown>).items as FacultyOption[])
        : [];

  return {
    roles: Array.isArray(obj.roles) ? (obj.roles as string[]) : ['admin', 'tutor', 'student', 'parent'],
    statuses: Array.isArray(obj.statuses)
      ? (obj.statuses as BackendUserStatus[])
      : ['active', 'pending', 'suspended'],
    faculties,
    cohorts: Array.isArray(obj.cohorts) ? (obj.cohorts as CohortOption[]) : [],
    students: Array.isArray(obj.students) ? (obj.students as StudentPickerOption[]) : [],
    parents: Array.isArray(obj.parents) ? (obj.parents as ParentPickerOption[]) : [],
  };
}

export const auditApi = {
  list: async (filters: AuditListFilters = {}) => {
    const env = await callStandard<{
      items?: AuditLogItem[];
      logs?: AuditLogItem[];
      pagination: PaginationMeta;
    }>(`/audit-logs${toQuery(filters)}`);
    const items = Array.isArray(env.data?.items)
      ? env.data.items
      : Array.isArray(env.data?.logs)
        ? env.data.logs
        : [];
    return {
      ...env,
      data: {
        items,
        pagination: env.data?.pagination ?? {
          current_page: 1,
          per_page: 20,
          total: items.length,
          last_page: 1,
        },
      },
    };
  },

  show: (id: number) => callStandard<AuditLogItem>(`/audit-logs/${id}`),

  stats: () => callStandard<AuditStatsPayload>('/audit-logs/stats'),

  chainHealth: () => callStandard<ChainHealthPayload>('/audit-logs/chain-health'),

  verifyChain: () => callStandard<VerifyChainPayload>('/audit-logs/verify-chain'),

  verify: (id: number) =>
    callStandard<VerifyLogPayload>(`/audit-logs/${id}/verify`, { method: 'POST' }),

  anchor: (id: number) =>
    callStandard<AuditLogItem>(`/audit-logs/${id}/anchor`, { method: 'POST' }),

  summarize: (id: number, tier: AiTier = 'fast') =>
    callStandard<AuditLogItem & { tier?: AiTier }>(`/audit-logs/${id}/summarize`, {
      method: 'POST',
      body: JSON.stringify({ tier }),
    }),

  aiDigest: (body: {
    module?: string;
    event_type?: string;
    verification_status?: string;
    actor_id?: number;
    date_from?: string;
    date_to?: string;
    search?: string;
    tier?: AiTier;
    limit?: number;
  }) =>
    callStandard<AiDigestPayload>('/audit-logs/ai/digest', {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  aiInvestigate: (body: {
    log_id?: number;
    module?: string;
    event_type?: string;
    verification_status?: string;
    date_from?: string;
    date_to?: string;
    tier?: AiTier;
    limit?: number;
  }) =>
    callStandard<AiInvestigatePayload>('/audit-logs/ai/investigate', {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  aiAsk: (body: {
    question: string;
    module?: string;
    event_type?: string;
    verification_status?: string;
    date_from?: string;
    date_to?: string;
    tier?: AiTier;
    limit?: number;
  }) =>
    callStandard<AiAskPayload>('/audit-logs/ai/ask', {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  exportCsv: (filters: AuditListFilters = {}) =>
    downloadCsv(`/audit-logs/export${toQuery(filters)}`, 'attendchain-audit-logs.csv'),
};

export const userApi = {
  me: () => callStandard<UserProfileRecord>('/users/me'),

  rotateToken: () =>
    callStandard<RotateTokenPayload>('/users/me/token', { method: 'POST' }),

  revokeToken: () =>
    callStandard<Record<string, unknown>>('/users/me/token', { method: 'DELETE' }),

  stats: () => callStandard<UserStatsPayload>('/users/stats'),

  options: async (): Promise<StandardApiEnvelope<UserProvisioningOptions>> => {
    const env = await callStandard<unknown>('/users/options');
    return { ...env, data: normalizeOptions(env.data) };
  },

  list: async (filters: UserListFilters = {}) => {
    const env = await callStandard<{
      users?: UserProfileRecord[];
      items?: UserProfileRecord[];
      pagination: PaginationMeta;
    }>(`/users${toQuery(filters)}`);
    const users = Array.isArray(env.data?.users)
      ? env.data.users
      : Array.isArray(env.data?.items)
        ? env.data.items
        : [];
    return {
      ...env,
      data: {
        users,
        pagination: env.data?.pagination ?? {
          current_page: 1,
          per_page: 20,
          total: users.length,
          last_page: 1,
        },
      },
    };
  },

  show: (id: number) => callStandard<UserProfileRecord>(`/users/${id}`),

  create: (payload: FormData | Record<string, unknown>) =>
    callStandard<UserProfileRecord>('/users', {
      method: 'POST',
      body: payload instanceof FormData ? payload : JSON.stringify(payload),
    }),

  update: (id: number, payload: FormData | Record<string, unknown>) => {
    if (payload instanceof FormData) {
      // PHP only populates $_FILES on POST requests; Laravel honors `_method=PATCH`.
      if (!payload.has('_method')) {
        payload.append('_method', 'PATCH');
      }
      return callStandard<UserProfileRecord>(`/users/${id}`, {
        method: 'POST',
        body: payload,
      });
    }
    return callStandard<UserProfileRecord>(`/users/${id}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    });
  },

  updateStatus: (id: number, status: BackendUserStatus, reason?: string) =>
    callStandard<UserProfileRecord>(`/users/${id}/status`, {
      method: 'PATCH',
      body: JSON.stringify({ status, ...(reason?.trim() ? { reason: reason.trim() } : {}) }),
    }),

  bulkStatus: (userIds: number[], status: BackendUserStatus, reason?: string) =>
    callStandard<BulkStatusResult>('/users/bulk-status', {
      method: 'PATCH',
      body: JSON.stringify({
        user_ids: userIds,
        status,
        ...(reason?.trim() ? { reason: reason.trim() } : {}),
      }),
    }),

  exportCsv: (filters: UserListFilters = {}) =>
    downloadCsv(`/users/export${toQuery(filters)}`, 'attendchain-users.csv'),

  parentLinks: (filters: { parent_user_id?: number; student_id?: number } = {}) =>
    callStandard<ParentLinksResponse>(`/users/parent-links${toQuery(filters)}`),

  createDirectLink: (body: { parent_user_id: number; student_id: number; note?: string }) =>
    callStandard<Record<string, unknown>>('/users/parent-links', {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  revokeLink: (studentId: number, parentUserId?: number) =>
    callStandard<Record<string, unknown>>(
      `/users/parent-links/${studentId}${toQuery({ parent_user_id: parentUserId })}`,
      { method: 'DELETE' }
    ),

  listInvitations: async (filters: InvitationListFilters = {}) => {
    const env = await callStandard<{
      invitations?: ParentInvitationItem[];
      items?: ParentInvitationItem[];
      pagination: PaginationMeta;
    }>(`/users/parent-links/invitations${toQuery(filters)}`);
    const invitations = Array.isArray(env.data?.invitations)
      ? env.data.invitations
      : Array.isArray(env.data?.items)
        ? env.data.items
        : [];
    return {
      ...env,
      data: {
        invitations,
        pagination: env.data?.pagination ?? {
          current_page: 1,
          per_page: 15,
          total: invitations.length,
          last_page: 1,
        },
      },
    };
  },

  createInvitation: (body: {
    parent_email?: string;
    student_id?: number;
    ttl_minutes?: number;
  }) =>
    callStandard<{
      invitation: ParentInvitationItem;
      invite_code: string;
    }>('/users/parent-links/invitations', {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  revokeInvitation: (invitationId: number) =>
    callStandard<Record<string, unknown>>(`/users/parent-links/invitations/${invitationId}`, {
      method: 'DELETE',
    }),

  acceptInvitation: (inviteCode: string) =>
    callStandard<Record<string, unknown>>('/users/parent-links/accept', {
      method: 'POST',
      body: JSON.stringify({ invite_code: inviteCode.trim().toUpperCase() }),
    }),
};
