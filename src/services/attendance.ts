/** Author: LIM SHEREEN (2509846) | M2 typed REST contract. */
export type Outcome = 'present' | 'late' | 'absent' | 'excused';
export type Verification = 'pending' | 'verified';
export type Filters = Record<string, string | number | undefined>;
export interface Pagination { current_page: number; last_page: number; total: number; per_page?: number }
export interface Demo { generator: string; run_id: string; synthetic: boolean; notice: string; week: number }
export interface AttendanceRecord {
  id: number; student_id: number; student_number?: string; student_name?: string; class_session_id: number;
  outcome: Outcome | null; verification_status: Verification; recording_method: string | null;
  checked_in_at: string | null; recorded_at: string | null; verified_at: string | null; version: number;
  demonstration: Demo | null; course_code?: string; course_name?: string; class_code?: string;
  starts_at?: string; ends_at?: string; session_date?: string; official_reportable?: boolean;
}
export interface AttendanceWindow {
  id: number; state: 'not_opened' | 'open' | 'closed'; is_demonstration: boolean;
  scheduled_starts_at: string; scheduled_ends_at: string; first_opened_at: string | null;
  late_deadline_at: string | null; correction_deadline_at: string; closed_at: string | null;
  finalized_at: string | null; suspended_at: string | null; roster_frozen_at: string | null;
}
export interface EligibleStudent { student_id: number; student_number: string; student_name: string }
export interface Session {
  session_id: number; class_id: number; class_code: string; course_code: string; course_name: string;
  academic_term_id: number; academic_term_code: string; academic_week: number;
  academic_groups: { id: number; label: string }[]; tutor_name: string | null; venue_code: string | null;
  academic_status: string; attendance_status: string; verification_status: string;
  academic_starts_at_raw: string; academic_ends_at_raw: string; starts_at: string | null; ends_at: string | null;
  earliest_open_at: string | null; correction_deadline_at: string | null; server_time: string;
  replacement_for_session_id: number | null; window: AttendanceWindow | null;
  capabilities: Record<'open' | 'manual' | 'close' | 'finalize' | 'verify' | 'correct' | 'credentials' | 'review', boolean>;
  attendance_counts: { total: number; present: number; late: number; absent: number; excused: number; pending: number } | null;
  own_record?: AttendanceRecord | null; eligible_students?: EligibleStudent[];
}
export interface Term { id: number; code: string; start_date: string; end_date: string; current_week: number; is_current: boolean }
export interface Sessions { classes?: { id: number; class_code: string; academic_term_id: number; course_id: number; course_offering_id: number; course_code: string; course_name: string }[]; sessions: Session[]; pagination: Pagination; terms: Term[]; server_time: string }
export interface RecordPage { records: AttendanceRecord[]; pagination: Pagination }
export interface Change {
  event_id: string; event_type: string; actor_type: string; actor_user_id: number | null; reason: string | null;
  before_values: Record<string, unknown> | null; after_values: Record<string, unknown>;
  occurred_at: string; audit_delivery_status: string; attendance_record_id?: number | null;
}
export interface Changes { changes: Change[]; pagination: Pagination }
export interface Credentials { session_id: number; window_id: number; server_time: string; pin_expires_at: string; pin: string;
  qr: { credential: string; expires_at: string; rotation_seconds: number } }
export interface SummaryRow {
  student_id: number; student_name: string; student_number: string; course_code: string; course_name: string;
  academic_term_code: string; class_id: number; class_code: string; teacher_name: string;
  present_count: number; late_count: number; absent_count: number; excused_count: number;
  total_sessions: number; completed_sessions: number; pending_verification_sessions: number; unrecorded_sessions: number;
  attendance_percentage: number | null; punctuality_percentage: number | null; low_attendance: boolean; demonstration_records: number;
}
export interface Summary { records: SummaryRow[]; recent_sessions: AttendanceRecord[];
  pagination: { total_groups: number; limit: number; truncated: boolean } }
export interface CentralResult { record: AttendanceRecord; session: { session_id: number; course_code: string; course_name: string; class_code: string; session_date: string; starts_at: string; ends_at: string } }
export interface AttendanceMetrics { present: number; late: number; absent: number; excused: number; total_sessions: number; attendance_percentage: number | null; punctuality_percentage: number | null; threshold: number; meets_requirement: boolean | null }
export interface StudentOverview { overall: AttendanceMetrics; subjects: (AttendanceMetrics & { course_id: number; course_code: string; course_name: string })[]; weekly: (AttendanceMetrics & { week: number; from: string; to: string })[]; terms: Term[]; selected_term_id: number | null; pending_sessions: number; server_time: string }
export const query = (filters: Filters = {}) => {
  const values = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => { if (value !== undefined && value !== '') values.set(key, String(value)); });
  return values.size ? `?${values}` : '';
};
let serverOffset = 0;
export const serverNow = () => Date.now() + serverOffset;
export function createAttendanceApi(transport: (path: string, init?: RequestInit) => Promise<Response>) {
  async function request<T>(path: string, method = 'GET', body?: unknown, signal?: AbortSignal): Promise<T> {
    const sent = Date.now();
    const res = await transport(`/attendance${path}`, { method, signal, cache: 'no-store',
      ...(body === undefined ? {} : { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }) });
    const envelope = await res.json();
    if (envelope?.success !== true || !Object.prototype.hasOwnProperty.call(envelope, 'data')) throw new Error('Invalid attendance response. Please refresh.');
    const data = envelope.data;
    const endpoint = path.split('?')[0];
    if (!data || typeof data !== 'object') throw new Error('Attendance service returned incomplete data.');
    if (endpoint === '/sessions' && (!Array.isArray(data.sessions) || !Array.isArray(data.terms) || !data.pagination)) throw new Error('Attendance session response is invalid.');
    if (['/records', '/my-records'].includes(endpoint) || endpoint.endsWith('/roster')) {
      if (!Array.isArray(data.records) || !data.pagination) throw new Error('Attendance record response is invalid.');
    }
    if (endpoint.endsWith('/changes') && (!Array.isArray(data.changes) || !data.pagination)) throw new Error('Attendance history response is invalid.');
    if (endpoint === '/analytics-summary' && (!Array.isArray(data.records) || !data.pagination)) throw new Error('Attendance summary response is invalid.');
    if (endpoint.endsWith('/credentials') || endpoint.endsWith('/pin/regenerate')) {
      if (!/^[0-9]{6}$/.test(data.pin) || typeof data.qr?.credential !== 'string' || !Number.isFinite(Date.parse(data.qr?.expires_at)) || !Number.isFinite(Date.parse(data.pin_expires_at))) throw new Error('Attendance credentials are unavailable.');
    }
    if (endpoint === '/my-overview' && (!data.overall || !Array.isArray(data.subjects) || !Array.isArray(data.weekly) || !Array.isArray(data.terms))) throw new Error('Attendance overview response is invalid.');
    if (endpoint === '/check-ins' && (!data.record?.id || !data.session?.session_id)) throw new Error('Attendance check-in result is invalid.');
    const timestamp = Date.parse(envelope.data?.server_time ?? envelope.meta?.timestamp);
    if (Number.isFinite(timestamp)) serverOffset = timestamp - (sent + Date.now()) / 2;
    return envelope.data as T;
  }
  return {
    centralCheckIn: (method: 'qr' | 'pin', credential: string) => request<CentralResult>('/check-ins', 'POST', { method, credential }),
    overview: (f: Filters = {}, signal?: AbortSignal) => request<StudentOverview>(`/my-overview${query(f)}`, 'GET', undefined, signal),
    sessions: (f: Filters = {}, signal?: AbortSignal) => request<Sessions>(`/sessions${query(f)}`, 'GET', undefined, signal),
    session: (id: number, signal?: AbortSignal) => request<Session>(`/sessions/${id}`, 'GET', undefined, signal),
    roster: (id: number, f: Filters = {}, signal?: AbortSignal) => request<RecordPage>(`/sessions/${id}/roster${query(f)}`, 'GET', undefined, signal),
    open: (id: number) => request<AttendanceWindow>(`/sessions/${id}/open`, 'POST', {}),
    credentials: (id: number, signal?: AbortSignal) => request<Credentials>(`/sessions/${id}/credentials`, 'GET', undefined, signal),
    regenerate: (id: number) => request<Credentials>(`/sessions/${id}/pin/regenerate`, 'POST', {}),
    close: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/close`, 'POST', { reason }),
    finalize: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/finalize`, 'POST', { reason }),
    review: (id: number, reason: string) => request<AttendanceWindow>(`/sessions/${id}/review`, 'POST', { reason }),
    manual: (id: number, student_id: number, outcome: Outcome, reason: string) => request<AttendanceRecord>(`/sessions/${id}/manual-records`, 'POST', { student_id, outcome, reason }),
    verify: (id: number) => request<{ records: AttendanceRecord[] }>(`/records/${id}/verify`, 'POST', {}),
    verifyAll: (id: number) => request<{ records: AttendanceRecord[] }>(`/sessions/${id}/verify`, 'POST', {}),
    correct: (id: number, outcome: Outcome, reason: string, version: number) => request<AttendanceRecord>(`/records/${id}`, 'PATCH', { outcome, reason, version }),
    checkIn: (id: number, method: 'qr' | 'pin', credential: string) => request<AttendanceRecord>(`/sessions/${id}/check-ins`, 'POST', { method, credential }),
    record: (id: number, signal?: AbortSignal) => request<AttendanceRecord>(`/records/${id}`, 'GET', undefined, signal),
    mine: (f: Filters = {}, signal?: AbortSignal) => request<RecordPage>(`/my-records${query(f)}`, 'GET', undefined, signal),
    records: (f: Filters = {}, signal?: AbortSignal) => request<RecordPage>(`/records${query(f)}`, 'GET', undefined, signal),
    changes: (id: number, f: Filters = {}, signal?: AbortSignal) => request<Changes>(`/records/${id}/changes${query(f)}`, 'GET', undefined, signal),
    sessionChanges: (id: number, f: Filters = {}, signal?: AbortSignal) => request<Changes>(`/sessions/${id}/changes${query(f)}`, 'GET', undefined, signal),
    summary: (f: Filters = {}, signal?: AbortSignal) => request<Summary>(`/analytics-summary${query(f)}`, 'GET', undefined, signal),
  };
}
/** Public QR envelope; credential generation/validation belongs exclusively to the server. */
export const encodeAttendanceQr = (session_id: number, credential: string) => JSON.stringify({ type: 'attendchain.attendance.v1', session_id, credential });
export function decodeAttendanceQr(text: string): { session_id: number; credential: string } {
  let value: unknown;
  try { value = JSON.parse(text); } catch { throw new Error('This is not an AttendChain attendance QR code.'); }
  const v = value as Record<string, unknown> | null;
  if (!v || v.type !== 'attendchain.attendance.v1' || typeof v.session_id !== 'number' || !Number.isSafeInteger(v.session_id) || v.session_id < 1 ||
      typeof v.credential !== 'string' || v.credential.length > 512 || !v.credential.length) throw new Error('Invalid attendance QR code.');
  return { session_id: v.session_id, credential: v.credential };
}