/** Author: LIM SHEREEN (2509846) | M2 typed REST contract. */
export type Outcome = 'present' | 'late' | 'absent' | 'excused';
export type Verification = 'pending' | 'verified';
export type Filters = Record<string, string | number | undefined>;
export type AttendanceFlagReason = 'duplicate_ip' | 'outside_geofence' | 'location_missing';
export interface DuplicateIpFlagDetail {
  ip: string;
  shared_count: number;
  peer_student_ids: number[];
}
export interface OutsideGeofenceFlagDetail {
  distance_meters: number;
  allowed_radius_meters: number;
  student_latitude: number;
  student_longitude: number;
  class_latitude: number;
  class_longitude: number;
}
export interface LocationMissingFlagDetail {
  allowed_radius_meters: number;
  class_latitude: number;
  class_longitude: number;
}
export interface AttendanceFlagDetails {
  duplicate_ip?: DuplicateIpFlagDetail;
  outside_geofence?: OutsideGeofenceFlagDetail;
  location_missing?: LocationMissingFlagDetail;
}
export interface AttendanceCheckInLocation {
  latitude: number;
  longitude: number;
  accuracy_meters: number | null;
}
export interface ClassLocation {
  latitude: number | null;
  longitude: number | null;
  radius_meters: number;
  configured: boolean;
}
export interface QrCheckInLocation {
  latitude: number;
  longitude: number;
  location_accuracy_meters?: number | null;
}
export interface OpenAttendancePayload {
  latitude?: number | null;
  longitude?: number | null;
  geofence_radius_meters?: number | null;
}
export interface CancelAttendancePayload {
  reason: string;
  version: number;
  mark_absent?: boolean | null;
}
export type AttendanceCheckInErrorCode =
  | 'QR_JWT_REQUIRED'
  | 'INVALID_QR'
  | 'EXPIRED_CREDENTIAL'
  | 'MOBILE_DEVICE_REQUIRED'
  | 'ALREADY_RECORDED'
  | 'NOT_ELIGIBLE'
  | 'ATTENDANCE_CLOSED'
  | 'ATTENDANCE_NOT_OPEN'
  | 'SESSION_CANCELLED'
  | 'SESSION_SUSPENDED'
  | 'RATE_LIMIT_EXCEEDED'
  | 'SERVICE_UNAVAILABLE'
  | 'NO_ACTIVE_SESSION';
export type AttendanceApiError = Error & {
  status?: number;
  code?: AttendanceCheckInErrorCode | string;
  retryAfterSeconds?: number;
  fieldErrors?: Record<string, string[]>;
};

export interface Pagination { current_page: number; last_page: number; total: number; per_page?: number }
export interface Demo { generator: string; run_id: string; synthetic: boolean; notice: string; week: number }
export interface AttendanceRecordStudent {
  id: number; student_id: number; student_number?: string; student_name?: string; class_session_id: number;
  outcome: Outcome | null; verification_status: Verification; recording_method: string | null;
  checked_in_at: string | null; recorded_at: string | null; verified_at: string | null; version: number;
  demonstration: Demo | null; course_code?: string; course_name?: string; class_code?: string;
  starts_at?: string; ends_at?: string; session_date?: string; official_reportable?: boolean;
  session_id?: number; class_type?: string; attendance_status?: Outcome | 'unresolved' | null;
}
export interface AttendanceRecordStaff extends AttendanceRecordStudent {
  is_flagged?: boolean;
  flag_reasons?: AttendanceFlagReason[];
  flag_details?: AttendanceFlagDetails | null;
  check_in_ip?: string | null;
  check_in_location?: AttendanceCheckInLocation | null;
  distance_from_class_meters?: number | null;
}
export type AttendanceRecord = AttendanceRecordStaff;
export interface AttendanceWindow {
  id: number; state: 'not_opened' | 'open' | 'closed'; is_demonstration: boolean;
  scheduled_starts_at: string; scheduled_ends_at: string; first_opened_at: string | null;
  late_deadline_at: string | null; correction_deadline_at: string; closed_at: string | null;
  finalized_at: string | null; suspended_at: string | null; roster_frozen_at: string | null;
  class_latitude?: number | null;
  class_longitude?: number | null;
  geofence_radius_meters?: number | null;
}
export interface EligibleStudent { student_id: number; student_number: string; student_name: string }
export interface Session {
  session_id: number; class_id: number; course_id?: number; class_code: string; course_code: string; course_name: string;
  academic_term_id: number; academic_term_code: string; academic_week: number;
  academic_groups: { id: number; label: string }[]; tutor_name: string | null; venue_code: string | null;
  academic_status: string; attendance_status: string; verification_status: string;
  academic_starts_at_raw: string; academic_ends_at_raw: string; starts_at: string | null; ends_at: string | null;
  earliest_open_at: string | null; correction_deadline_at: string | null; server_time: string;
  replacement_for_session_id: number | null; window: AttendanceWindow | null;
  capabilities: Record<'open' | 'manual' | 'close' | 'finalize' | 'verify' | 'correct' | 'cancel' | 'credentials' | 'review', boolean>;
  attendance_counts: { total: number; present: number; late: number; absent: number; excused: number; pending: number; checked_in?: number; flagged?: number } | null;
  class_location?: ClassLocation;
  own_record?: AttendanceRecord | null; eligible_students?: EligibleStudent[];
}
export interface Term { id: number; code: string; start_date: string; end_date: string; current_week: number; is_current: boolean }
export interface Sessions { classes?: { id: number; class_code: string; academic_term_id: number; course_id: number; course_offering_id: number; course_code: string; course_name: string }[]; sessions: Session[]; pagination: Pagination; terms: Term[]; server_time: string }
export interface AttendanceBrowse { items: { id: number; name: string; code: string; description: string }[]; tutors: { id: number; name: string }[]; pagination: Pagination }
export interface RecordPage { records: AttendanceRecordStaff[]; pagination: Pagination }
export interface StudentRecordPage { records: AttendanceRecordStudent[]; pagination: Pagination }
export interface Change {
  event_id: string; event_type: string; actor_type: string; actor_user_id: number | null; reason: string | null;
  before_values: Record<string, unknown> | null; after_values: Record<string, unknown>;
  occurred_at: string; audit_delivery_status: string; attendance_record_id?: number | null;
}
export interface Changes { changes: Change[]; pagination: Pagination }
export interface Credentials {
  session_id: number;
  window_id: number;
  server_time: string;
  pin_expires_at?: string;
  pin?: string;
  attendance_code?: string;
  attendance_code_expires_at?: string;
  self_service_mode?: 'qr_jwt_only' | string;
  qr: {
    token?: string;
    credential: string;
    token_type?: 'JWT' | string;
    algorithm?: 'HS256' | string;
    issued_at?: string;
    expires_at: string;
    ttl_seconds?: number;
    rotation_seconds: number;
  };
}
export const getQrToken = (credentials: Credentials): string =>
  (credentials.qr?.token || credentials.qr?.credential || '').trim();

export interface SummaryRow {
  student_id: number; student_name: string; student_number: string; course_code: string; course_name: string;
  academic_term_code: string; class_id: number; class_code: string; teacher_name: string;
  present_count: number; late_count: number; absent_count: number; excused_count: number;
  total_sessions: number; completed_sessions: number; pending_verification_sessions: number; unrecorded_sessions: number;
  attendance_percentage: number | null; punctuality_percentage: number | null; low_attendance: boolean; demonstration_records: number;
}
export interface Summary { records: SummaryRow[]; recent_sessions: AttendanceRecord[];
  pagination: { total_groups: number; limit: number; truncated: boolean } }
export interface CentralResult { record: AttendanceRecordStudent; session: { session_id: number; course_code: string; course_name: string; class_code: string; session_date: string; starts_at: string; ends_at: string } }
export interface AttendanceMetrics { present: number; late: number; absent: number; excused: number; total_sessions: number; attendance_percentage: number | null; punctuality_percentage: number | null; threshold: number; meets_requirement: boolean | null }
export interface StudentOverview { overall: AttendanceMetrics; subjects: (AttendanceMetrics & { course_id: number; course_code: string; course_name: string })[]; weekly: (AttendanceMetrics & { week: number; from: string; to: string })[]; terms: Term[]; selected_term_id: number | null; pending_sessions: number; server_time: string }
export const query = (filters: Filters = {}) => {
  const values = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === '') return;
    values.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
  });
  return values.size ? `?${values}` : '';
};
let serverOffset = 0;
export const serverNow = () => Date.now() + serverOffset;

const buildCheckInPayload = (method: 'qr', credential: string, location?: QrCheckInLocation | null) => {
  if (method !== 'qr' || typeof credential !== 'string' || !credential.trim() || credential.length > 2048) throw new Error('Invalid attendance QR credential.');
  if (location && (!Number.isFinite(location.latitude) || Math.abs(location.latitude) > 90 || !Number.isFinite(location.longitude) || Math.abs(location.longitude) > 180 || (location.location_accuracy_meters != null && (!Number.isFinite(location.location_accuracy_meters) || location.location_accuracy_meters < 0 || location.location_accuracy_meters > 100000)))) throw new Error('Invalid check-in location.');
  return {
  method: 'qr',
  credential: credential.trim(),
  ...(location
    ? {
        latitude: location.latitude,
        longitude: location.longitude,
        ...(location.location_accuracy_meters != null
          ? { location_accuracy_meters: location.location_accuracy_meters }
          : {}),
      }
    : {}),
  };
};

const buildOpenPayload = (payload?: OpenAttendancePayload): OpenAttendancePayload => {
  if (!payload) return {};
  const hasAnyValue =
    payload.latitude != null ||
    payload.longitude != null ||
    payload.geofence_radius_meters != null;
  if (!hasAnyValue) return {};
  if ((payload.latitude == null) !== (payload.longitude == null)) throw new Error('Latitude and longitude must be provided together.');
  if (payload.latitude != null && (!Number.isFinite(payload.latitude) || Math.abs(payload.latitude) > 90 || !Number.isFinite(payload.longitude) || Math.abs(payload.longitude!) > 180)) throw new Error('Invalid class location.');
  if (payload.geofence_radius_meters != null && (!Number.isInteger(payload.geofence_radius_meters) || payload.geofence_radius_meters < 1 || payload.geofence_radius_meters > 5000)) throw new Error('Invalid geofence radius.');
  const body: OpenAttendancePayload = {};
  if (payload.latitude !== undefined) body.latitude = payload.latitude;
  if (payload.longitude !== undefined) body.longitude = payload.longitude;
  if (payload.geofence_radius_meters !== undefined) body.geofence_radius_meters = payload.geofence_radius_meters;
  return body;
};

export function createAttendanceApi(transport: (path: string, init?: RequestInit) => Promise<Response>, getRole?: () => string | undefined) {
  const studentFilters = (filters: Filters, alwaysStudent = false): Filters => {
    if (!alwaysStudent && getRole?.() !== 'student') return filters;
    const { flagged: _flagged, ...safe } = filters;
    return safe;
  };
  async function request<T>(path: string, method = 'GET', body?: unknown, signal?: AbortSignal): Promise<T> {
    const sent = Date.now();
    const res = await transport(`/attendance${path}`, { method, signal, cache: 'no-store',
      ...(body === undefined ? {} : { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }) });
    const envelope = await res.json();
    if (!res.ok || envelope?.success === false) {
      const data = envelope?.data && typeof envelope.data === 'object' && !Array.isArray(envelope.data) ? envelope.data : {};
      const error: AttendanceApiError = new Error(typeof envelope?.message === 'string' ? envelope.message : 'Attendance request failed.');
      error.status = res.status;
      if (typeof data.code === 'string') error.code = data.code;
      if (typeof data.retry_after_seconds === 'number' && Number.isFinite(data.retry_after_seconds)) error.retryAfterSeconds = data.retry_after_seconds;
      const errors = data.errors ?? envelope?.errors;
      if (errors && typeof errors === 'object' && !Array.isArray(errors)) error.fieldErrors = errors;
      throw error;
    }
    if (envelope?.success !== true || !Object.prototype.hasOwnProperty.call(envelope, 'data')) throw new Error('Invalid attendance response. Please refresh.');
    const data = envelope.data;
    const endpoint = path.split('?')[0];
    const isObject = (value: unknown): value is Record<string, unknown> => value !== null && typeof value === 'object' && !Array.isArray(value);
    if (!data || typeof data !== 'object' || Array.isArray(data)) throw new Error('Attendance service returned incomplete data.');
    if (endpoint === '/browse' && (!Array.isArray(data.items) || !Array.isArray(data.tutors) || !isObject(data.pagination))) throw new Error('Attendance directory response is invalid.');
    if (endpoint === '/sessions' && (!Array.isArray(data.sessions) || !Array.isArray(data.terms) || !isObject(data.pagination))) throw new Error('Attendance session response is invalid.');
    if (['/records', '/my-records'].includes(endpoint) || endpoint.endsWith('/roster')) {
      if (!Array.isArray(data.records) || !isObject(data.pagination)) throw new Error('Attendance record response is invalid.');
    }
    if (endpoint.endsWith('/changes') && (!Array.isArray(data.changes) || !isObject(data.pagination))) throw new Error('Attendance history response is invalid.');
    if (endpoint === '/analytics-summary' && (!Array.isArray(data.records) || !isObject(data.pagination))) throw new Error('Attendance summary response is invalid.');
    if (endpoint.endsWith('/credentials') || endpoint.endsWith('/pin/regenerate')) {
      const qrToken = data.qr?.token;
      const hasValidQrToken =
        typeof qrToken === 'string' && qrToken.trim().length > 0 && qrToken.length <= 2048;
      const hasValidQrExpiry =
        typeof data.qr?.expires_at === 'string' && Number.isFinite(Date.parse(data.qr.expires_at));
      const validMetadata = data.self_service_mode === 'qr_jwt_only' && data.qr?.token_type === 'JWT' && data.qr?.algorithm === 'HS256' && typeof data.qr?.issued_at === 'string' && Number.isFinite(Date.parse(data.qr.issued_at)) && Number.isFinite(data.qr?.ttl_seconds) && data.qr.ttl_seconds > 0 && Number.isFinite(data.qr?.rotation_seconds) && data.qr.rotation_seconds > 0;
      if (!hasValidQrToken || !hasValidQrExpiry || !validMetadata || typeof data.server_time !== 'string' || !Number.isFinite(Date.parse(data.server_time))) {
        throw new Error('Attendance credentials are unavailable.');
      }
    }
    if (endpoint === '/my-overview' && (!isObject(data.overall) || !Array.isArray(data.subjects) || !Array.isArray(data.weekly) || !Array.isArray(data.terms))) throw new Error('Attendance overview response is invalid.');
    if (endpoint === '/check-ins' && (!data.record?.id || !data.session?.session_id)) throw new Error('Attendance check-in result is invalid.');
    const timestamp = Date.parse(envelope.data?.server_time ?? envelope.meta?.timestamp);
    if (Number.isFinite(timestamp)) serverOffset = timestamp - (sent + Date.now()) / 2;
    return envelope.data as T;
  }
  return {
    centralCheckIn: (method: 'qr', credential: string, location?: QrCheckInLocation | null) =>
      request<CentralResult>('/check-ins', 'POST', buildCheckInPayload(method, credential, location)),
    overview: (f: Filters = {}, signal?: AbortSignal) => request<StudentOverview>(`/my-overview${query(studentFilters(f, true))}`, 'GET', undefined, signal),
    browse: (f: Filters = {}, signal?: AbortSignal) => request<AttendanceBrowse>(`/browse${query(f)}`, 'GET', undefined, signal),
    sessions: (f: Filters = {}, signal?: AbortSignal) => request<Sessions>(`/sessions${query(f)}`, 'GET', undefined, signal),
    session: (id: number, signal?: AbortSignal) => request<Session>(`/sessions/${id}`, 'GET', undefined, signal),
    roster: (id: number, f: Filters = {}, signal?: AbortSignal) => request<RecordPage>(`/sessions/${id}/roster${query(f)}`, 'GET', undefined, signal),
    open: (id: number, payload?: OpenAttendancePayload) =>
      request<AttendanceWindow>(`/sessions/${id}/open`, 'POST', buildOpenPayload(payload)),
    credentials: (id: number, signal?: AbortSignal) => request<Credentials>(`/sessions/${id}/credentials`, 'GET', undefined, signal),
    regenerate: (id: number) => request<Credentials>(`/sessions/${id}/pin/regenerate`, 'POST', {}),
    close: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/close`, 'POST', { reason }),
    finalize: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/finalize`, 'POST', { reason }),
    review: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/review`, 'POST', { reason }),
    manual: (id: number, student_id: number, outcome: Outcome, reason: string) => request<AttendanceRecord>(`/sessions/${id}/manual-records`, 'POST', { student_id, outcome, reason }),
    verify: (id: number) => request<{ records: AttendanceRecord[] }>(`/records/${id}/verify`, 'POST', {}),
    verifySelected: (id: number, records: { id: number; version: number }[]) => request<{ records: AttendanceRecord[] }>(`/sessions/${id}/verify`, 'POST', { records }),
    verifyAll: (id: number) => request<{ records: AttendanceRecord[] }>(`/sessions/${id}/verify`, 'POST', {}),
    correct: (id: number, outcome: Outcome, reason: string, version: number) => request<AttendanceRecord>(`/records/${id}`, 'PATCH', { outcome, reason, version }),
    cancel: (id: number, reason: string, version: number, mark_absent?: boolean | null) =>
      request<AttendanceRecord>(`/records/${id}/cancel`, 'POST', {
        reason,
        version,
        ...(mark_absent !== undefined ? { mark_absent } : {}),
      }),
    checkIn: (id: number, method: 'qr', credential: string, location?: QrCheckInLocation | null) =>
      request<AttendanceRecordStudent>(`/sessions/${id}/check-ins`, 'POST', buildCheckInPayload(method, credential, location)),
    record: (id: number, signal?: AbortSignal) => request<AttendanceRecord>(`/records/${id}`, 'GET', undefined, signal),
    mine: (f: Filters = {}, signal?: AbortSignal) => request<StudentRecordPage>(`/my-records${query(studentFilters(f, true))}`, 'GET', undefined, signal),
    records: (f: Filters = {}, signal?: AbortSignal) => request<RecordPage>(`/records${query(studentFilters(f))}`, 'GET', undefined, signal),
    changes: (id: number, f: Filters = {}, signal?: AbortSignal) => request<Changes>(`/records/${id}/changes${query(studentFilters(f))}`, 'GET', undefined, signal),
    sessionChanges: (id: number, f: Filters = {}, signal?: AbortSignal) => request<Changes>(`/sessions/${id}/changes${query(f)}`, 'GET', undefined, signal),
    summary: (f: Filters = {}, signal?: AbortSignal) => request<Summary>(`/analytics-summary${query(studentFilters(f))}`, 'GET', undefined, signal),
  };
}

const JWT_SEGMENT_RE = /^[A-Za-z0-9_-]+$/;

const isJwtShape = (value: string): boolean => {
  const parts = value.split('.');
  return parts.length === 3 && parts.every((part) => part.length > 0 && JWT_SEGMENT_RE.test(part));
};

const decodeBase64UrlJson = (segment: string): Record<string, unknown> | null => {
  const base64 = segment.replace(/-/g, '+').replace(/_/g, '/');
  const padLength = (4 - (base64.length % 4)) % 4;
  const padded = `${base64}${'='.repeat(padLength)}`;
  try {
    const decoded = atob(padded);
    const parsed: unknown = JSON.parse(decoded);
    return parsed !== null && typeof parsed === 'object' && !Array.isArray(parsed)
      ? (parsed as Record<string, unknown>)
      : null;
  } catch {
    return null;
  }
};

/** Public QR codec; JWT signing and validation belong exclusively to the server. */
export const encodeAttendanceQr = (tokenOrSessionId: string | number, credential?: string): string => {
  if (typeof tokenOrSessionId === 'string') return tokenOrSessionId.trim();
  const trimmed = String(credential ?? '').trim();
  if (isJwtShape(trimmed)) return trimmed;
  throw new Error('Invalid attendance QR credential.');
};

export function decodeAttendanceQr(text: string): { session_id?: number; credential: string } {
  const trimmed = text.trim();
  if (/^[0-9]{6}$/.test(trimmed)) {
    throw new Error('Code-only check-in is disabled. Please scan the live QR code shown by your tutor.');
  }
  if (trimmed.length === 0 || trimmed.length > 2048) {
    throw new Error('Invalid attendance QR code.');
  }

  const parts = trimmed.split('.');
  if (parts.length === 3 && parts[0].length > 0 && parts[1].length > 0 && JWT_SEGMENT_RE.test(parts[0]) && JWT_SEGMENT_RE.test(parts[1])) {
    if (parts[2].length === 0 || !JWT_SEGMENT_RE.test(parts[2])) {
      throw new Error('Invalid attendance QR code.');
    }
    const header = decodeBase64UrlJson(parts[0]);
    const payload = decodeBase64UrlJson(parts[1]);
    if (
      !header ||
      !payload ||
      header.alg !== 'HS256' ||
      (header.typ !== undefined && header.typ !== 'JWT')
    ) {
      throw new Error('Invalid attendance QR code.');
    }
    const sid = payload.sid;
    return typeof sid === 'number' && Number.isSafeInteger(sid) && sid > 0
      ? { session_id: sid, credential: trimmed }
      : { credential: trimmed };
  }

  if (trimmed.startsWith('{')) {
    try {
      const parsed: unknown = JSON.parse(trimmed);
      if (parsed !== null && typeof parsed === 'object') {
        throw new Error('Invalid attendance QR code.');
      }
    } catch (err) {
      if (err instanceof Error && err.message === 'Invalid attendance QR code.') throw err;
    }
  }

  throw new Error('This is not an AttendChain attendance QR code.');
}