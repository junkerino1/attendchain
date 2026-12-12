import { createAttendanceApi } from './attendance';
import { createCatalogueApi } from './catalogue';
import { responseError } from './httpError';
import { parseVenueList, parseVenueRecord, type VenuePayload, type VenueRecord } from './venues';
import { isReplacementDate, parseReplacementAvailability, type ReplacementAvailability } from './replacementAvailability';
/** AttendChain browser API. Requests use the signed-in user's bearer token across modules. */

import {
  INITIAL_TUTORS,
  INITIAL_VENUES,
  INITIAL_COURSES,
  INITIAL_STUDENTS,
  INITIAL_TIMETABLE_SLOTS,
  INITIAL_LEAVE_REQUESTS,
  INITIAL_REPLACEMENT_REQUESTS,
  INITIAL_BLOCKCHAIN_LOGS,
  INITIAL_NOTIFICATIONS,
  INITIAL_ANALYTICS,
} from '../data/mockData';
import {
  Course,
  Student,
  Tutor,
  Venue,
  TimetableSlot,
  LeaveRequest,
  LeaveQuotaOverview,
  LeaveQuotaLedger,
  LeaveFormOptions,
  ReplacementRequest,
  ReplacementFormOptions,
  BlockchainAuditLog,
  NotificationItem,
  AnalyticsSummary,
  CriticalStudent,
  AlertPolicyConfig,
  AlertTriggerResult,
  LeaveTrendsCourseRow,
  ParentLinkedStudent,
  ParentStudentOverview,
  UserRole,
} from '../types';

import { parseTutorEligibility, type TutorEligibility } from './tutorEligibility';
import { parseCourseTutorAssignments, type CourseTutorAssignments } from './courseAssignments';
import { parseCourseEligibleStaff, type EligibleCourseStaff, type AssignCourseStaffInput } from './courseAssignments';
import { parseProgramme, parseProgrammes, prepareProgrammeInput, type Programme, type CreateProgrammeInput, type CreateAcademicLevelInput } from './programmes';
import { parseFacultyCourses, type FacultyCourse } from './courses';
import { createTimetableApi } from './timetableApi';
import type { TimetableResult } from './timetable';
import { parseConfirmOfferings, parseTimetableOptions, type ConfirmOfferingsResult, type TimetableDraftResult } from './timetableOptions';
import { parseTutorAvailability, prepareTutorAvailability, type TutorAvailability, type TutorAvailabilityWindow } from './tutorAvailability';
import { CURRENT_TERM } from '../config/academic';
import { clearSession, isUserRole, readSession, TOKEN_KEY } from './session';

const RAW_API_BASE_URL = (import.meta.env.VITE_API_BASE_URL ?? (import.meta.env.DEV ? 'http://localhost:8000/api' : '/api')).trim().replace(/\/+$/, '');

const resolveApiBaseUrl = (base: string): string => {
  if (!base) return '';
  const cleaned = base.replace(/\/v1$/i, '');
  if (cleaned.endsWith('/api')) return cleaned;
  return `${cleaned}/api`;
};

const API_BASE_URL = resolveApiBaseUrl(RAW_API_BASE_URL);
const AUTH_BASE_URL = API_BASE_URL || 'http://localhost:8000/api';

const getActiveRole = (): UserRole => {
  const session = readSession();
  if (!session) throw new Error('Please sign in to continue.');
  return session.role;
};

const buildQueryString = (params: Record<string, string | number | boolean | null | undefined>): string => {
  const qs = new URLSearchParams();
  Object.entries(params).forEach(([key, val]) => {
    if (val !== undefined && val !== null && val !== '') {
      qs.set(key, String(val));
    }
  });
  const encoded = qs.toString();
  return encoded ? `?${encoded}` : '';
};

interface ApiErrorBody {
  message?: string;
  desc?: string;
  errors?: Record<string, string[]>;
  data?: {
    errors?: Record<string, string[]>;
    message?: string;
    code?: string;
    retry_after_seconds?: number;
  };
}

const extractErrorMessageFromBody = (
  body: ApiErrorBody | null,
  status: number,
  fallback: string
): string => {
  const validationErrors = body?.errors ?? body?.data?.errors;
  if (validationErrors && typeof validationErrors === 'object') {
    const firstKey = Object.keys(validationErrors)[0];
    const firstMsg = firstKey ? validationErrors[firstKey]?.[0] : undefined;
    if (firstMsg) return firstMsg;
  }
  if (body?.desc) return body.desc;
  if (body?.message) return body.message;
  if (body?.data?.message) return body.data.message;
  return `${fallback} (HTTP ${status})`;
};

async function apiJsonRequest<T>(path: string, init: RequestInit = {}): Promise<T> {
  if (!API_BASE_URL) {
    throw new Error('The portal service is currently unavailable.');
  }

  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  const res = await apiRequest(path, { ...init, headers });

  const body = await res.json();
  // The shared API envelope wraps legacy Module 4/5 { status, data } responses.
  if (body?.success === true && body.data?.status === 'ok' && Object.prototype.hasOwnProperty.call(body.data, 'data')) {
    return body.data as T;
  }
  return body as T;
}

const unwrapEnvelope = <T>(raw: unknown): T => {
  if (raw && typeof raw === 'object') {
    const obj = raw as Record<string, unknown>;
    if ('success' in obj && 'meta' in obj && 'data' in obj) {
      return unwrapEnvelope<T>(obj.data);
    }
    if ('status' in obj && obj.status === 'ok' && 'data' in obj && !('effective_default_policy' in obj) && !('links' in obj)) {
      return obj.data as T;
    }
  }
  return raw as T;
};

async function module3Request<T>(path: string, init: RequestInit = {}, unwrap = true): Promise<T> {
  const headers = new Headers(init.headers);
  if (init.body && !(init.body instanceof FormData)) headers.set('Content-Type', 'application/json');
  const res = await apiRequest(path, { ...init, headers });
  const json = await res.json();
  const result = unwrap ? unwrapEnvelope<T>(json) : (json as T);
  if (json?.success !== false && !['GET', 'HEAD'].includes((init.method ?? 'GET').toUpperCase()) && /^\/(leaves|replacements)(\/|$)/.test(path)) {
    window.dispatchEvent(new Event('approvals-updated'));
  }
  return result;
}

interface BackendLeaveRecord {
  id: number;
  reference_code: string;
  student_id: number;
  student?: { id?: number; student_number?: string; name?: string | null } | null;
  academic_term_id?: number | null;
  academic_term_code?: string | null;
  course_offering_id?: number | null;
  course?: { course_offering_id?: number; offering_code?: string; code?: string; name?: string } | null;
  class_session_id?: number | null;
  leave_type: string;
  leave_type_label?: string;
  start_date: string;
  end_date: string;
  total_days: number;
  reason: string;
  attachment_name?: string | null;
  attachment_reference?: string | null;
  has_attachment_file?: boolean;
  attachment_mime?: string | null;
  status: string;
  available_transitions?: { can_approve: boolean; can_reject: boolean; can_cancel: boolean };
  reviewer_name?: string | null;
  review_remarks?: string | null;
  reviewed_at?: string | null;
  metadata?: {
    quota_snapshot?: {
      used_before?: number;
      pending_before?: number;
      effective_limit?: number;
      remaining_after_submission?: number;
    };
  };
  created_at?: string | null;
}

const mapLeaveStatus = (status: string): LeaveRequest['status'] => {
  const s = (status || '').toLowerCase();
  if (s === 'approved') return 'Approved';
  if (s === 'rejected') return 'Rejected';
  if (s === 'cancelled') return 'Cancelled';
  return 'Pending';
};

const mapBackendLeave = (rec: BackendLeaveRecord): LeaveRequest => {
  const snapshot = rec.metadata?.quota_snapshot;
  const effectiveLimit = Number(snapshot?.effective_limit ?? 10);
  const usedBefore = Number(snapshot?.used_before ?? 0);
  const pendingBefore = Number(snapshot?.pending_before ?? 0);
  const totalDays = Number(rec.total_days ?? 1);
  const rawBefore = Math.max(0, effectiveLimit - usedBefore - pendingBefore);
  const after = snapshot?.remaining_after_submission !== undefined
    ? Number(snapshot.remaining_after_submission)
    : Math.max(0, rawBefore - totalDays);
  const before = snapshot?.remaining_after_submission !== undefined
    ? after + totalDays
    : rawBefore;

  return {
    id: rec.reference_code || String(rec.id),
    backend_id: rec.id,
    reference_code: rec.reference_code,
    student_id: rec.student?.student_number || String(rec.student_id),
    student_db_id: rec.student_id,
    student_name: rec.student?.name || `Student #${rec.student_id}`,
    programme: rec.academic_term_code ? `Term ${rec.academic_term_code}` : 'FOCS',
    leave_type: rec.leave_type_label || rec.leave_type,
    leave_type_code: rec.leave_type,
    course_offering_id: rec.course_offering_id ?? null,
    course_code: rec.course?.code ?? null,
    course_name: rec.course?.name ?? null,
    class_session_id: rec.class_session_id ?? null,
    start_date: rec.start_date,
    end_date: rec.end_date,
    days: Number(rec.total_days ?? 1),
    affected_classes: rec.course?.code
      ? [`${rec.course.code} ${rec.course.name || ''}`.trim()]
      : ['All Enrolled Courses'],
    reason: rec.reason,
    proof_document: rec.attachment_name || 'No attachment',
    attachment_reference: rec.attachment_reference ?? null,
    has_attachment_file: Boolean(rec.has_attachment_file),
    attachment_mime: rec.attachment_mime ?? null,
    status: mapLeaveStatus(rec.status),
    submitted_at: formatTimestamp(rec.created_at),
    approved_by: rec.reviewer_name || undefined,
    approved_at: rec.reviewed_at || undefined,
    rejection_reason: rec.status === 'rejected' ? (rec.review_remarks || undefined) : undefined,
    review_remarks: rec.review_remarks ?? null,
    available_transitions: rec.available_transitions,
    quota_balance_before: before,
    quota_balance_after: after,
  };
};

const normalizeLeaveTypeCode = (value?: string): string => {
  const v = (value || '').trim().toLowerCase();
  if (v === 'medical' || v.includes('medical')) return 'medical';
  if (v === 'compassionate' || v.includes('compassionate') || v.includes('emergency')) return 'compassionate';
  if (v === 'academic_event' || v.includes('representation') || v.includes('academic') || v.includes('varsity')) return 'academic_event';
  if (v === 'personal' || v.includes('personal')) return 'personal';
  return 'other';
};

interface BackendReplacementRecord {
  id: number;
  reference_code: string;
  class_session_id: number;
  original_session?: {
    id?: number;
    session_date?: string | null;
    starts_at?: string | null;
    ends_at?: string | null;
    status?: string;
  } | null;
  replacement_session_id?: number | null;
  tutor_id?: number;
  tutor?: { id?: number; staff_number?: string; name?: string | null } | null;
  course_offering_id?: number | null;
  course?: { course_offering_id?: number; offering_code?: string; code?: string; name?: string } | null;
  proposed_venue_id?: number | null;
  proposed_venue?: { id?: number; code?: string; venue_type?: string; capacity?: number } | null;
  proposed_date: string;
  proposed_start_time: string;
  proposed_end_time: string;
  reason: string;
  status: string;
  available_transitions?: { can_approve: boolean; can_reject: boolean; can_cancel: boolean };
  has_venue_conflict?: boolean;
  has_tutor_conflict?: boolean;
  reviewer_name?: string | null;
  review_remarks?: string | null;
}

const mapReplacementStatus = (status: string): ReplacementRequest['status'] => {
  const s = (status || '').toLowerCase();
  if (s === 'approved') return 'Approved';
  if (s === 'rejected') return 'Rejected';
  if (s === 'cancelled') return 'Cancelled';
  return 'Pending Approval';
};

const formatTimeShort = (timeStr?: string | null): string => {
  if (!timeStr) return '';
  return timeStr.slice(0, 5);
};

const formatIsoTimeRange = (startsAt?: string | null, endsAt?: string | null): string => {
  if (!startsAt) return '';
  const start = new Date(startsAt);
  const end = endsAt ? new Date(endsAt) : null;
  if (Number.isNaN(start.getTime())) return '';
  const fmt = (d: Date) =>
    d.toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit', hour12: false });
  return end && !Number.isNaN(end.getTime()) ? `${fmt(start)} - ${fmt(end)}` : fmt(start);
};

const mapBackendReplacement = (rec: BackendReplacementRecord): ReplacementRequest => {
  const origDate = rec.original_session?.session_date || '';
  const origTime = formatIsoTimeRange(rec.original_session?.starts_at, rec.original_session?.ends_at);
  const startShort = formatTimeShort(rec.proposed_start_time);
  const endShort = formatTimeShort(rec.proposed_end_time);

  return {
    id: rec.reference_code || String(rec.id),
    backend_id: rec.id,
    reference_code: rec.reference_code,
    class_session_id: rec.class_session_id,
    replacement_session_id: rec.replacement_session_id ?? null,
    course_offering_id: rec.course_offering_id ?? null,
    course_code: rec.course?.code || 'COURSE',
    course_name: rec.course?.name || '',
    class_group: rec.course?.offering_code || `Session #${rec.class_session_id}`,
    tutor: rec.tutor?.name || (rec.tutor?.staff_number ? `Tutor ${rec.tutor.staff_number}` : 'Assigned Tutor'),
    original_date: origTime ? `${origDate} (${origTime})` : origDate || `Session #${rec.class_session_id}`,
    proposed_date: rec.proposed_date,
    proposed_time_block: startShort && endShort ? `${startShort} - ${endShort}` : `${rec.proposed_start_time} - ${rec.proposed_end_time}`,
    proposed_start_time: startShort,
    proposed_end_time: endShort,
    proposed_venue_id: rec.proposed_venue_id ?? null,
    venue: rec.proposed_venue?.code || 'TBA',
    reason: rec.reason,
    status: mapReplacementStatus(rec.status),
    approved_by: rec.reviewer_name || (rec.status === 'pending' ? 'Pending Faculty Admin' : 'Faculty Admin Office'),
    review_remarks: rec.review_remarks ?? null,
    has_venue_conflict: Boolean(rec.has_venue_conflict),
    has_tutor_conflict: Boolean(rec.has_tutor_conflict),
    available_transitions: rec.available_transitions,
    student_notified: rec.status === 'approved',
  };
};

const formatTimestamp = (iso?: string | null): string => {
  if (!iso) return 'Just now';
  const parsed = new Date(iso);
  if (Number.isNaN(parsed.getTime())) return iso;
  return parsed.toLocaleString('en-MY', {
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
};

interface BackendNotificationRecord {
  id: number;
  recipient_user_id?: number;
  recipient_email?: string | null;
  student_id?: number | null;
  course_offering_id?: number | null;
  leave_request_id?: number | null;
  class_replacement_request_id?: number | null;
  event_type: string;
  channel?: string;
  subject: string;
  message: string;
  metadata?: Record<string, unknown>;
  status?: 'pending' | 'sent' | 'failed';
  error_message?: string | null;
  sent_at?: string | null;
  read_at?: string | null;
  is_read?: boolean;
  created_at?: string | null;
}

const mapNotificationType = (eventType: string): string => {
  if (eventType === 'low_attendance' || eventType === 'low_attendance_alert') return 'attendance_low';
  if (eventType.includes('enrol')) return 'class_enrol';
  if (eventType.includes('leave') || eventType.includes('replacement')) return 'leave_replacement';
  if (eventType.includes('login') || eventType.includes('security')) return 'login_alert';
  return eventType || 'general';
};

const mapNotificationCategory = (eventType: string): string => {
  if (eventType === 'low_attendance' || eventType === 'low_attendance_alert') return 'Attendance Warning';
  if (eventType.includes('leave')) return 'Leave Update';
  if (eventType.includes('replacement')) return 'Class Replacement';
  if (eventType.includes('enrol')) return 'Course Enrolment';
  if (eventType.includes('login') || eventType.includes('security')) return 'Security Alert';
  return eventType
    .split('_')
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(' ');
};

const mapNotificationUrgency = (
  record: BackendNotificationRecord
): NotificationItem['urgency'] => {
  if (record.status === 'failed' || record.event_type === 'low_attendance' || record.event_type === 'low_attendance_alert') return 'danger';
  if (record.event_type.includes('reject') || record.event_type.includes('login')) return 'warning';
  if (record.event_type.includes('approve')) return 'success';
  if (record.event_type.includes('replacement') || record.event_type.includes('enrol')) return 'info';
  return 'neutral';
};

const mapNotificationLink = (record: BackendNotificationRecord, role: UserRole): string => {
  const { event_type: event, student_id: studentId } = record;
  const child = studentId ? `?student_id=${studentId}` : '';
  if (event === 'low_attendance' || event === 'low_attendance_alert') {
    if (role === 'parent') return '/parent/attendance' + child;
    if (role === 'student') return '/student/attendance';
    if (role === 'admin') return '/admin/risk';
  }
  if (event === 'enrollment') {
    if (role === 'parent') return '/parent/timetable' + child;
    if (role === 'student') return '/student/timetable';
  }
  if (event === 'login_alert') return '/account';
  return '';
};

const mapNotificationRecord = (
  record: BackendNotificationRecord,
  role: UserRole = getActiveRole()
): NotificationItem => ({
  id: String(record.id),
  backend_id: record.id,
  recipient_user_id: record.recipient_user_id,
  recipient_email: record.recipient_email ?? null,
  student_id: record.student_id ?? null,
  course_offering_id: record.course_offering_id,
  leave_request_id: record.leave_request_id,
  class_replacement_request_id: record.class_replacement_request_id,
  type: mapNotificationType(record.event_type),
  event_type: record.event_type,
  category: mapNotificationCategory(record.event_type),
  title: record.subject,
  message: record.message,
  timestamp: formatTimestamp(record.created_at || record.sent_at),
  is_read: Boolean(record.is_read || record.read_at),
  urgency: mapNotificationUrgency(record),
  status: record.status,
  error_message: record.error_message ?? null,
  target_role: role === 'parent' ? 'parent' : String(record.metadata?.target_role || role),
  link: mapNotificationLink(record, role),
});

export interface ClassTurnUpRow {
  class_id: number;
  class_code: string;
  class_type: string;
  course_offering_id: number;
  academic_term_code: string;
  course_code: string;
  course_name: string;
  faculty_code: string;
  teacher_name?: string;
  enrolled_students: number;
  total_student_sessions: number;
  present_count: number;
  late_count: number;
  absent_count: number;
  excused_count?: number;
  turn_up_rate: number;
}

type TurnUpReport = {
  data_status?: 'available' | 'empty' | 'unavailable' | 'demo';
  summary?: { total_classes?: number; overall_turn_up_rate?: number; total_present?: number; total_late?: number };
  rows?: ClassTurnUpRow[];
  chart_data?: { labels?: string[]; turn_up_rates?: number[] };
};

interface BackendAnalyticsOverviewPayload {
  active_policy?: {
    policy_id?: number;
    academic_term_id?: number | null;
    min_attendance_percentage?: number;
    late_warning_threshold?: number;
    alert_cooldown_days?: number;
  };
  reports?: {
    turn_up?: TurnUpReport;
    low_attendance?: {
      summary?: {
        threshold_percentage?: number;
        total_evaluated?: number;
        at_risk_count?: number;
        below_threshold_count?: number;
      };
      rows?: Array<{
        student_id: number;
        student_number: string;
        student_name: string;
        academic_term_id: number;
        course_offering_id: number;
        course_code: string;
        teacher_name?: string;
        absent_count: number;
        late_count: number;
        total_sessions?: number;
        attendance_percentage: number;
        risk_level: string;
        threshold_percentage?: number;
        late_warning_threshold?: number;
        cooldown_active?: boolean;
      }>;
    };
    leave_trends?: {
      data_status?: 'available' | 'empty' | 'unavailable' | 'demo';
      data_sources?: Record<string, string>;
      summary?: {
        leave?: {
          total?: number;
          approved?: number;
          rejected?: number;
          pending?: number;
          approval_rate?: number;
          avg_quota_utilization_pct?: number;
        };
        replacement?: {
          total?: number;
          approved?: number;
          pending?: number;
          approval_rate?: number;
        };
      };
      rows?: LeaveTrendsCourseRow[];
      chart_data?: {
        labels?: string[];
        leave_requests?: number[];
        replacements?: number[];
      };
    };
  };
  notification_stats?: {
    sent?: number;
  };
}

const mapOverviewToAnalyticsSummary = (
  payload: BackendAnalyticsOverviewPayload,
  fallbackAnalytics: AnalyticsSummary
): AnalyticsSummary => {
  const turnUp = payload.reports?.turn_up;
  const lowAtt = payload.reports?.low_attendance;
  const leaveTrends = payload.reports?.leave_trends;
  const turnUpRows = turnUp?.rows ?? [];

  const departmentBuckets: Record<string, { attended: number; total: number; rates: number[] }> = {};
  const classTypeBuckets: Record<string, { attended: number; late: number; total: number }> = {};

  turnUpRows.forEach((row) => {
    const deptKey = row.course_code ? `${row.faculty_code || 'FOCS'} · ${row.course_code}` : row.faculty_code || 'FOCS';
    if (!departmentBuckets[deptKey]) {
      departmentBuckets[deptKey] = { attended: 0, total: 0, rates: [] };
    }
    const sessions = Number(row.present_count || 0) + Number(row.late_count || 0) + Number(row.absent_count || 0);
    const attended = Number(row.present_count || 0) + Number(row.late_count || 0);
    departmentBuckets[deptKey].attended += attended;
    departmentBuckets[deptKey].total += sessions;
    departmentBuckets[deptKey].rates.push(Number(row.turn_up_rate || 0));

    const classLabel = row.class_type
      ? `${row.class_type.charAt(0).toUpperCase()}${row.class_type.slice(1)} (${row.class_code})`
      : row.class_code;
    const bandKey = [row.course_code, classLabel].filter(Boolean).join(' · ');
    if (!classTypeBuckets[bandKey]) {
      classTypeBuckets[bandKey] = { attended: 0, late: 0, total: 0 };
    }
    classTypeBuckets[bandKey].attended += attended;
    classTypeBuckets[bandKey].late += Number(row.late_count || 0);
    classTypeBuckets[bandKey].total += sessions;
  });

  const departmentRates: Record<string, number> = {};
  Object.entries(departmentBuckets).forEach(([key, bucket]) => {
    departmentRates[key] =
      bucket.total > 0
        ? Number(((bucket.attended / bucket.total) * 100).toFixed(1))
        : Number((bucket.rates.reduce((acc, r) => acc + r, 0) / Math.max(1, bucket.rates.length)).toFixed(1));
  });

  const timeSlotBreakdown: Record<string, { turn_up: number; late_rate: number }> = {};
  Object.entries(classTypeBuckets).forEach(([key, bucket]) => {
    timeSlotBreakdown[key] = {
      turn_up: bucket.total > 0 ? Number(((bucket.attended / bucket.total) * 100).toFixed(1)) : 0,
      late_rate: bucket.total > 0 ? Number(((bucket.late / bucket.total) * 100).toFixed(1)) : 0,
    };
  });

  const labels =
    turnUpRows.length > 0
      ? turnUpRows.map((r) => r.class_code || r.course_code)
      : turnUp?.chart_data?.labels?.length
      ? turnUp.chart_data.labels
      : [];

  const turnUpSeries =
    turnUpRows.length > 0
      ? turnUpRows.map((r) => Number(r.turn_up_rate ?? 0))
      : turnUp?.chart_data?.turn_up_rates?.length
      ? turnUp.chart_data.turn_up_rates
      : [];

  const lateSeries =
    turnUpRows.length > 0
      ? turnUpRows.map((r) =>
          r.total_student_sessions > 0
            ? Number(((Number(r.late_count || 0) / Number(r.total_student_sessions)) * 100).toFixed(1))
            : 0
        )
      : [];

  const threshold = Number(
    lowAtt?.summary?.threshold_percentage ?? payload.active_policy?.min_attendance_percentage ?? 80
  );

  const rawRiskRows = lowAtt?.rows ?? [];
  const criticalRows: CriticalStudent[] = rawRiskRows
    .filter(
      (r) =>
        (r.risk_level && r.risk_level !== 'compliant') ||
        Number(r.attendance_percentage) < threshold
    )
    .map((row) => ({
      id: row.student_number,
      student_db_id: row.student_id,
      course_offering_id: row.course_offering_id,
      academic_term_id: row.academic_term_id,
      name: row.student_name,
      course: row.course_code,
      tutor: row.teacher_name || 'Assigned Tutor',
      attendance: Number(row.attendance_percentage ?? 0),
      status:
        row.risk_level === 'late_warning'
          ? `Late warning${row.late_warning_threshold ? ` · ${row.late_warning_threshold} late limit` : ''}`
          : Number(row.attendance_percentage) < (row.threshold_percentage ?? threshold)
          ? `Below ${row.threshold_percentage ?? threshold}% minimum`
          : 'At Risk',
      absent_count: Number(row.absent_count ?? 0),
      late_count: Number(row.late_count ?? 0),
      total_sessions: row.total_sessions,
      cooldown_active: Boolean(row.cooldown_active),
      risk_level: row.risk_level,
    }));

  const belowThresholdCount = Number(
    lowAtt?.summary?.below_threshold_count ??
      lowAtt?.summary?.at_risk_count ??
      criticalRows.length
  );

  return {
    overall_turn_up_rate: Number(
      turnUp?.summary?.overall_turn_up_rate ?? 0
    ),
    total_students_monitored: Number(
      lowAtt?.summary?.total_evaluated ?? 0
    ),
    barred_risk_students: belowThresholdCount,
    pending_leave_requests: Number(
      leaveTrends?.summary?.leave?.pending ?? 0
    ),
    pending_replacements: Number(
      leaveTrends?.summary?.replacement?.pending ?? 0
    ),
    blockchain_verified_actions: 0,
    department_rates:
      departmentRates,
    time_slot_breakdown:
      timeSlotBreakdown,
    monthly_trend: {
      labels,
      turn_up: turnUpSeries,
      late: lateSeries,
    },
    source: turnUp?.data_status === 'available' ? 'backend' : (turnUp?.data_status ?? 'unavailable'),
    critical_low_attendance_students: criticalRows,
    leave_trends_summary: leaveTrends
      ? {
          total_leaves: Number(leaveTrends.summary?.leave?.total ?? 0),
          approved_leaves: Number(leaveTrends.summary?.leave?.approved ?? 0),
          pending_leaves: Number(leaveTrends.summary?.leave?.pending ?? 0),
          rejected_leaves: Number(leaveTrends.summary?.leave?.rejected ?? 0),
          approval_rate: Number(leaveTrends.summary?.leave?.approval_rate ?? 0),
          avg_quota_utilization_pct: Number(
            leaveTrends.summary?.leave?.avg_quota_utilization_pct ?? 0
          ),
          total_replacements: Number(leaveTrends.summary?.replacement?.total ?? 0),
          approved_replacements: Number(leaveTrends.summary?.replacement?.approved ?? 0),
          pending_replacements: Number(leaveTrends.summary?.replacement?.pending ?? 0),
          replacement_approval_rate: Number(
            leaveTrends.summary?.replacement?.approval_rate ?? 0
          ),
          data_status: leaveTrends.data_status ?? 'unavailable',
          source: leaveTrends.data_sources?.leave_module ?? leaveTrends.data_sources?.leave,
          monthly_labels: leaveTrends.chart_data?.labels ?? [],
          monthly_leave_requests: leaveTrends.chart_data?.leave_requests ?? [],
          monthly_replacements: leaveTrends.chart_data?.replacements ?? [],
          by_course: leaveTrends.rows ?? [],
        }
      : undefined,
    active_policy: payload.active_policy
      ? {
          id: payload.active_policy.policy_id,
          academic_term_id: payload.active_policy.academic_term_id ?? null,
          min_attendance_percentage: Number(
            payload.active_policy.min_attendance_percentage ?? 80
          ),
          late_warning_threshold: Number(payload.active_policy.late_warning_threshold ?? 3),
          alert_cooldown_days: Number(payload.active_policy.alert_cooldown_days ?? 7),
        }
      : fallbackAnalytics.active_policy,
  };
};

/** Shared transport for current and future authenticated backend requests. */
export async function apiRequest(path: string, options: RequestInit = {}): Promise<Response> {
  if (!path.startsWith('/') || path.startsWith('//')) throw new Error('Unable to complete this request.');
  if (!readSession()) {
    clearSession();
    throw new Error('Your session has expired. Please sign in again.');
  }
  const token = localStorage.getItem(TOKEN_KEY);
  const headers = new Headers(options.headers);
  if (!headers.has('Accept')) headers.set('Accept', 'application/json');
  headers.set('Authorization', `Bearer ${token}`);
  const response = await fetch(`${AUTH_BASE_URL}${path}`, { ...options, headers });
  if (response.status === 401 && localStorage.getItem(TOKEN_KEY) === token) {
    clearSession();
    throw new Error('Your session has expired. Please sign in again.');
  }
  if (!response.ok) {
    if (path.startsWith('/attendance/') || path.startsWith('/venue')) {
      let body: ApiErrorBody | null = null;
      try {
        body = (await (typeof response.clone === 'function' ? response.clone().json() : response.json())) as ApiErrorBody;
      } catch {
        // Non-JSON response body
      }
      const error = new Error(extractErrorMessageFromBody(body, response.status, 'Request failed'));
      const metadata: Record<string, unknown> = { status: response.status };
      if (typeof body?.data?.code === 'string') {
        metadata.code = body.data.code;
      }
      if (typeof body?.data?.retry_after_seconds === 'number' && Number.isFinite(body.data.retry_after_seconds)) {
        metadata.retryAfterSeconds = body.data.retry_after_seconds;
      }
      const fieldErrors =
        body?.data?.errors && typeof body.data.errors === 'object' && !Array.isArray(body.data.errors)
          ? body.data.errors
          : body?.errors && typeof body.errors === 'object' && !Array.isArray(body.errors)
            ? body.errors
            : undefined;
      if (fieldErrors) {
        metadata.fieldErrors = fieldErrors;
      }
      Object.assign(error, metadata);
      throw error;
    }
    throw await responseError(response);
  }
  return response;
}


export interface SessionUserPayload {
  id?: number;
  id_number?: string;
  faculty?: string;
  name: string;
  email: string;
  role: UserRole;
  avatar: string;
}

class StorageStore {
  private get<T>(key: string, defaultValue: T, validate?: (val: unknown) => boolean): T {
    try {
      const item = localStorage.getItem(`tarumt_${key}`);
      if (!item) return defaultValue;
      const parsed = JSON.parse(item);
      if (validate && !validate(parsed)) {
        this.set(key, defaultValue);
        return defaultValue;
      }
      return parsed as T;
    } catch {
      return defaultValue;
    }
  }

  private getArray<T>(key: string, defaultValue: T[]): T[] {
    return this.get(key, defaultValue, Array.isArray);
  }

  private set<T>(key: string, value: T): void {
    try {
      localStorage.setItem(`tarumt_${key}`, JSON.stringify(value));
    } catch {
      // Storage full or unavailable
    }
  }

  // Reactive accessors
  courses = {
    get: (): Course[] => this.getArray('courses', INITIAL_COURSES),
    set: (v: Course[]) => this.set('courses', v),
  };
  students = {
    get: (): Student[] => this.getArray('students', INITIAL_STUDENTS),
    set: (v: Student[]) => this.set('students', v),
  };
  tutors = {
    get: (): Tutor[] => this.getArray('tutors', INITIAL_TUTORS),
    set: (v: Tutor[]) => this.set('tutors', v),
  };
  venues = {
    get: (): Venue[] => this.getArray('venues', INITIAL_VENUES),
    set: (v: Venue[]) => this.set('venues', v),
  };
  timetable = {
    get: (): TimetableSlot[] =>
      this.get(
        'timetable',
        INITIAL_TIMETABLE_SLOTS,
        (v): v is TimetableSlot[] => Array.isArray(v) && v.length >= INITIAL_TIMETABLE_SLOTS.length
      ),
    set: (v: TimetableSlot[]) => this.set('timetable', v),
  };
  leaves = {
    get: (): LeaveRequest[] => this.getArray('leaves', INITIAL_LEAVE_REQUESTS),
    set: (v: LeaveRequest[]) => this.set('leaves', v),
  };
  replacements = {
    get: (): ReplacementRequest[] => this.getArray('replacements', INITIAL_REPLACEMENT_REQUESTS),
    set: (v: ReplacementRequest[]) => this.set('replacements', v),
  };
  auditLogs = {
    get: (): BlockchainAuditLog[] => this.getArray('auditLogs', INITIAL_BLOCKCHAIN_LOGS),
    set: (v: BlockchainAuditLog[]) => this.set('auditLogs', v),
  };
  notifications = {
    get: (): NotificationItem[] => this.getArray('notifications', INITIAL_NOTIFICATIONS),
    set: (v: NotificationItem[]) => this.set('notifications', v),
  };
  analytics = {
    get: (): AnalyticsSummary =>
      this.get(
        'analytics',
        INITIAL_ANALYTICS,
        (v): v is AnalyticsSummary =>
          Boolean(
            v &&
              typeof v === 'object' &&
              (v as AnalyticsSummary).monthly_trend &&
              Array.isArray((v as AnalyticsSummary).critical_low_attendance_students)
          )
      ),
    set: (v: AnalyticsSummary) => this.set('analytics', v),
  };
}

export const store = new StorageStore();

async function parseLogin(response: Response) {
  const result = await response.json().catch(() => null);
  if (!response.ok || result?.success !== true) {
    throw new Error(typeof result?.message === 'string' ? result.message : 'Sign-in failed. Please try again.');
  }
  const data = result.data;
  const user = data?.user;
  // Normalize faculty-admin API role names to the existing frontend admin routes.
  const role = user?.role === 'faculty_admin' || user?.role === 'faculty-admin' ? 'admin' : user?.role;
  if (typeof data?.access_token !== 'string' || !data.access_token.trim() ||
      data.token_type?.toLowerCase() !== 'bearer' ||
      typeof data.expires_in !== 'number' || !Number.isFinite(data.expires_in) || data.expires_in <= 0 ||
      !user || typeof user.name !== 'string' || typeof user.email !== 'string' || !isUserRole(role)) {
    throw new Error('Sign-in returned an invalid session. Please try again.');
  }
  const avatar = user.name.trim().split(/\s+/).map((part: string) => part[0]).slice(0, 2).join('');
  return { access_token: data.access_token, expires_in: data.expires_in, user: { ...user, role, avatar } };
}

export const api = {
  catalogue: createCatalogueApi(apiRequest),
  attendance: createAttendanceApi(apiRequest),
  // Config
  getBaseUrl(): string {
    return API_BASE_URL;
  },
  isExternalBackendEnabled(): boolean {
    return Boolean(API_BASE_URL);
  },

  // Auth
  async devLogin(email: string): Promise<{
    access_token: string; expires_in: number; user: SessionUserPayload;
  }> {
    const response = await fetch(`${AUTH_BASE_URL}/auth/dev-login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ email }),
    });
    return parseLogin(response);
  },

  async exchangeGoogleCredential(credential: string) {
    const response = await fetch(`${AUTH_BASE_URL}/auth/google`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ credential }),
    });
    return parseLogin(response);
  },

  async getTutorEligibility(signal?: AbortSignal): Promise<TutorEligibility[]> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to view tutor eligibility.');
    const [directory, response] = await Promise.all([api.catalogue.tutors(signal), apiRequest('/tutor/eligibility', { signal })]);
    const eligibility = parseTutorEligibility(await response.json());
    return directory.map((tutor) => ({ tutor_number: tutor.staff_number, name: tutor.name,
      eligible_courses: eligibility.find((item) => item.tutor_number === tutor.staff_number)?.eligible_courses ?? [] }));
  },

  async updateTutorEligibility(tutorNumber: string, courseCodes: string[]): Promise<void> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to edit tutor eligibility.');
    if (!tutorNumber.trim() || !Array.isArray(courseCodes) || courseCodes.some((code) => typeof code !== 'string' || !code.trim())) {
      throw new Error('Select valid course codes for this tutor.');
    }
    const response = await apiRequest('/tutor/eligibility', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ tutor_number: tutorNumber, eligible_courses: [...new Set(courseCodes.map((code) => code.trim()))] }),
    });
    if (response.status === 204) return;
    const result = await response.json();
    if (result?.success !== true) {
      throw new Error(typeof result?.message === 'string' ? result.message : 'Could not save tutor eligibility. Please try again.');
    }
  },

  async getCourseTutorAssignments(code: string, signal?: AbortSignal, term?: string): Promise<CourseTutorAssignments> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to view course assignments.');
    if (!code.trim()) throw new Error('Select a valid course.');
    const selectedTerm = term?.trim() || CURRENT_TERM.trim() || import.meta.env.current_term || '202611';
    const query = new URLSearchParams({ term: selectedTerm, code });
    const response = await apiRequest(`/course/tutor?${query}`, { signal });
    return parseCourseTutorAssignments(await response.json());
  },

  async getCourseEligibleStaff(code: string, signal?: AbortSignal): Promise<EligibleCourseStaff[]> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to assign staff.');
    const response = await apiRequest(`/course/eligibility?${new URLSearchParams({ course: code })}`, { signal });
    const eligibility: unknown = await response.json();
    return parseCourseEligibleStaff(eligibility, code);
  },

  async assignCourseStaff(input: AssignCourseStaffInput): Promise<void> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to assign staff.');
    const response = await apiRequest('/course/assign', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(input),
    });
    const result = await response.json();
    if (result?.success !== true) throw new Error(typeof result?.message === 'string' ? result.message : 'Could not save staff assignments.');
  },

  async getProgrammes(signal?: AbortSignal): Promise<Programme[]> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to view programmes.');
    if (!user.faculty) throw new Error('Your faculty is missing. Please sign out and sign in again.');
    const query = new URLSearchParams({ faculty: user.faculty });
    const response = await apiRequest(`/programme?${query}`, { signal });
    return parseProgrammes(await response.json());
  },

  async getProgramme(programmeCode: string, signal?: AbortSignal): Promise<Programme> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to view programmes.');
    const code = programmeCode.trim();
    if (!code || ['.', '..'].includes(code)) throw new Error('Select a valid programme.');
    const response = await apiRequest(`/programme/${encodeURIComponent(code)}`, { signal });
    return parseProgramme(await response.json());
  },

  async createProgramme(input: CreateProgrammeInput): Promise<string> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to create a programme.');
    const body = prepareProgrammeInput(input);
    if (!user.faculty || body.faculty_code !== user.faculty.toUpperCase()) throw new Error('Select your assigned faculty.');
    const response = await apiRequest('/programme', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
    });
    const result = await response.json();
    if (result?.success !== true) throw new Error(typeof result?.message === 'string' ? result.message : 'Could not create the programme. Please try again.');
    return typeof result.message === 'string' ? result.message : 'Programme created successfully.';
  },

  async createAcademicLevel(programmeCode: string, input: CreateAcademicLevelInput): Promise<string> {
    const programme = await api.getProgramme(programmeCode);
    const level = programme.academic_levels.find((item) => item.year === input.year && item.semester === input.semester);
    if (!level) throw new Error('Choose an existing academic level returned by the server.');
    await api.catalogue.createGroups({ academic_level: level.academic_level, term: input.term, intake_code: input.intake_code, group_count: input.group_count });
    return 'Academic groups prepared successfully.';
  },

  async getFacultyCourses(signal?: AbortSignal, term?: string): Promise<FacultyCourse[]> {
    const user = readSession();
    if (!user || user.role !== 'admin') throw new Error('Please sign in as an admin to view faculty courses.');
    if (!user.faculty) throw new Error('Your faculty is missing. Please sign out and sign in again.');
    if (term !== undefined && (!term.trim() || term.length > 30)) throw new Error('Select a valid term.');
    const query = new URLSearchParams({ faculty: user.faculty }); if (term) query.set('term', term);
    const response = await apiRequest(`/course?${query}`, { signal });
    return parseFacultyCourses(await response.json());
  },

  // Legacy sample screens use these methods only in explicit demo mode.
  // Courses
  async getCourses(): Promise<Course[]> {
    return store.courses.get();
  },

  async createCourse(course: Partial<Course>): Promise<Course> {
    const newCourse: Course = {
      code: course.code || 'BACS3999',
      name: course.name || 'New Integrated Course',
      credit_hours: course.credit_hours || 3,
      faculty: 'FOCS',
      programme: course.programme || 'RSW (Software Engineering)',
      tutor: course.tutor || 'Dr. Ooi Jun Kang',
      enrolled_count: course.enrolled_count || 30,
      classes: ['RSW G1'],
      turn_up_rate: 100,
    };
    const list = [newCourse, ...store.courses.get()];
    store.courses.set(list);
    return newCourse;
  },

  // Timetable
  async getStudentAcademicGroup(signal?: AbortSignal, term?: string): Promise<string> {
    const user = readSession();
    if (!user || user.role !== 'student') throw new Error('Please sign in as a student to view your timetable.');
    if (!user.id_number) throw new Error('Your student ID is missing. Please sign out and sign in again.');
    const response = await apiRequest('/student/academic-group', {
      method: 'POST', signal,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ role: 'student', id_number: user.id_number, term }),
    });
    const result = await response.json();
    if (result?.success !== true) {
      throw new Error(typeof result?.message === 'string' ? result.message : 'Could not retrieve your academic group.');
    }
    const group = result.data?.academic_group;
    if (typeof group !== 'string' || !group.trim()) {
      throw new Error('No academic group is assigned to your account. Please contact your faculty.');
    }
    return group.trim();
  },

  ...createTimetableApi(apiRequest),

  async getStudentTimetables(term: string, week: number, signal?: AbortSignal): Promise<TimetableResult[]> {
    if (readSession()?.role !== 'student') throw new Error('Please sign in as a student to view your timetable.');
    return createTimetableApi(apiRequest).getPersonalTimetables('student', term, week, signal);
  },

  async getParentTimetables(studentId: number, term: string, week: number, signal?: AbortSignal) {
    if (readSession()?.role !== 'parent') throw new Error('Please sign in as a parent to view this timetable.');
    return createTimetableApi(apiRequest).getLinkedStudentTimetables(studentId, term, week, signal);
  },

  async getTutorTimetables(term: string, week: number, signal?: AbortSignal): Promise<TimetableResult[]> {
    if (readSession()?.role !== 'tutor') throw new Error('Please sign in as a tutor to view your timetable.');
    return createTimetableApi(apiRequest).getPersonalTimetables('tutor', term, week, signal);
  },

  async getTutorAvailability(signal?: AbortSignal): Promise<TutorAvailability> {
    if (readSession()?.role !== 'tutor') throw new Error('Please sign in as a tutor to view availability preferences.');
    const response = await apiRequest('/tutor/availability', { signal });
    return parseTutorAvailability(await response.json());
  },

  async updateTutorAvailability(availability: TutorAvailabilityWindow[]): Promise<TutorAvailability> {
    if (readSession()?.role !== 'tutor') throw new Error('Please sign in as a tutor to update availability preferences.');
    const prepared = prepareTutorAvailability(availability);
    const response = await apiRequest('/tutor/availability', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ availability: prepared }),
    });
    return parseTutorAvailability(await response.json());
  },

  async getTermCodes(signal?: AbortSignal): Promise<string[]> {
    const response = await apiRequest('/term-code', { signal });
    return parseTimetableOptions(await response.json(), 'term_codes');
  },

  async getAcademicLevels(signal?: AbortSignal): Promise<string[]> {
    const faculty = readSession()?.faculty;
    if (!faculty) throw new Error('Your faculty is missing. Please sign out and sign in again.');
    const response = await apiRequest(`/academic-level?${new URLSearchParams({ faculty })}`, { signal });
    return parseTimetableOptions(await response.json(), 'academic_levels');
  },

  async confirmOfferings(term: string, signal?: AbortSignal): Promise<ConfirmOfferingsResult> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to confirm offerings.');
    const trimmed = term.trim();
    if (!trimmed) throw new Error('Choose a term from the list.');
    const response = await apiRequest('/offerings', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ term: trimmed }),
      signal,
    });
    return parseConfirmOfferings(await response.json());
  },

  async generateTimetableDraft(input: { term_code: string; academic_level?: string }, signal?: AbortSignal): Promise<TimetableDraftResult> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to generate a timetable.');
    const response = await apiRequest('/timetables/generate', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(input), signal,
    });
    const result = await response.json();
    if (result?.success !== true || !Number.isSafeInteger(result.data?.draft_id) || !Number.isSafeInteger(result.data?.version)) {
      throw new Error(result?.message || 'Could not generate the timetable draft.');
    }
    return result.data;
  },

  async getTimetable(): Promise<TimetableSlot[]> {
    return store.timetable.get();
  },

  async addTimetableSlot(slot: Partial<TimetableSlot>): Promise<TimetableSlot> {
    const newSlot: TimetableSlot = {
      id: `SLOT-${Date.now().toString().slice(-4)}`,
      day: slot.day || 'Monday',
      day_idx: slot.day_idx || 1,
      time_block: slot.time_block || 'Morning',
      start_time: slot.start_time || '10:00',
      end_time: slot.end_time || '12:00',
      course_code: slot.course_code || 'BMIT3173',
      course_name: slot.course_name || 'Integrative Programming',
      type: slot.type || 'Lecture',
      venue: slot.venue || 'CB102',
      tutor: slot.tutor || 'Dr. Ooi Jun Kang',
      group: slot.group || 'RSW G1',
      color: slot.color || 'blue',
      status: 'Scheduled',
    };
    const list = [...store.timetable.get(), newSlot];
    store.timetable.set(list);
    return newSlot;
  },

  async getStudents(): Promise<Student[]> {
    return store.students.get();
  },

  async getTutors(): Promise<Tutor[]> {
    return store.tutors.get();
  },

  async getVenues(): Promise<Venue[]> {
    return store.venues.get();
  },

  async getVenueList(signal?: AbortSignal): Promise<VenueRecord[]> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to view venues.');
    const response = await apiRequest('/venue', { signal });
    return parseVenueList(await response.json());
  },

  async getVenue(id: number, signal?: AbortSignal): Promise<VenueRecord> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to view venues.');
    const response = await apiRequest(`/venue/${id}`, { signal });
    const json = await response.json();
    return parseVenueRecord(json?.data?.venue ?? json?.venue);
  },

  async createVenue(payload: VenuePayload): Promise<VenueRecord> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to create venues.');
    const response = await apiRequest('/venue', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const json = await response.json();
    if (json?.success === false) {
      throw new Error(typeof json?.message === 'string' ? json.message : 'Could not create venue.');
    }
    return parseVenueRecord(json?.data?.venue ?? json?.venue);
  },

  async updateVenue(payload: VenuePayload): Promise<VenueRecord> {
    if (readSession()?.role !== 'admin') throw new Error('Please sign in as an admin to update venues.');
    const response = await apiRequest('/venue', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const json = await response.json();
    if (json?.success === false) {
      throw new Error(typeof json?.message === 'string' ? json.message : 'Could not update venue.');
    }
    return parseVenueRecord(json?.data?.venue ?? json?.venue);
  },

  async getLeaves(params?: {
    status?: string;
    leave_type?: string;
    course_offering_id?: number;
  }): Promise<LeaveRequest[]> {
    if (API_BASE_URL) {
      const qs = buildQueryString({
        per_page: 100,
        ...(params ?? {}),
      });
      const res = await module3Request<{ data?: BackendLeaveRecord[] } | BackendLeaveRecord[]>(
        `/leaves${qs}`
      );
      const rows = Array.isArray(res) ? res : res?.data ?? [];
      return rows.map(mapBackendLeave);
    }
    return store.leaves.get();
  },

  async getLeaveOptions(): Promise<LeaveFormOptions> {
    if (API_BASE_URL) {
      return await module3Request<LeaveFormOptions>('/leaves/options');
    }
    return {
      student: null,
      leave_types: [
        { value: 'medical', label: 'Medical Leave' },
        { value: 'compassionate', label: 'Compassionate / Emergency' },
        { value: 'academic_event', label: 'Academic / University Event' },
        { value: 'personal', label: 'Personal Leave' },
        { value: 'other', label: 'Other Leave' },
      ],
      course_offerings: store.courses.get().map((c, idx) => ({
        id: idx + 1,
        offering_code: `${c.code}-202610`,
        course_code: c.code,
        course_name: c.name,
        academic_term_id: 1,
        academic_term_code: '2026-10',
      })),
      academic_terms: [{ id: 1, code: '2026-10', start_date: '2026-10-05', end_date: '2027-01-24' }],
    };
  },

  async submitLeave(req: Partial<LeaveRequest> & { attachmentFile?: File | null }): Promise<LeaveRequest> {
    if (API_BASE_URL) {
      const leaveTypeCode = req.leave_type_code || normalizeLeaveTypeCode(req.leave_type);

      if (req.attachmentFile) {
        const formData = new FormData();
        formData.append('leave_type', leaveTypeCode);
        if (req.start_date) formData.append('start_date', req.start_date);
        if (req.end_date) formData.append('end_date', req.end_date);
        if (req.reason) formData.append('reason', req.reason);
        if (req.student_db_id) formData.append('student_id', String(req.student_db_id));
        if (req.course_offering_id) formData.append('course_offering_id', String(req.course_offering_id));
        if (req.class_session_id) formData.append('class_session_id', String(req.class_session_id));
        if (req.proof_document) formData.append('attachment_name', req.proof_document);
        formData.append('attachment', req.attachmentFile);

        const created = await module3Request<BackendLeaveRecord>('/leaves', {
          method: 'POST',
          body: formData,
        });
        window.dispatchEvent(new Event('notifications-updated'));
        return mapBackendLeave(created);
      }

      const payload: Record<string, unknown> = {
        leave_type: leaveTypeCode,
        start_date: req.start_date,
        end_date: req.end_date,
        reason: req.reason,
      };
      if (req.student_db_id) payload.student_id = req.student_db_id;
      if (req.course_offering_id) payload.course_offering_id = req.course_offering_id;
      if (req.class_session_id) payload.class_session_id = req.class_session_id;
      if (req.proof_document) payload.attachment_name = req.proof_document;
      if (req.attachment_reference) payload.attachment_reference = req.attachment_reference;

      const created = await module3Request<BackendLeaveRecord>('/leaves', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendLeave(created);
    }

    const newLeave: LeaveRequest = {
      id: `LV-2026-00${Math.floor(100 + Math.random() * 900)}`,
      student_id: req.student_id || '23WMD04812',
      student_name: req.student_name || 'Bryan Lee Chun Kit',
      programme: req.programme || 'RSW (Software Engineering)',
      leave_type: req.leave_type || 'Medical Leave (MC)',
      start_date: req.start_date || '2026-11-15',
      end_date: req.end_date || '2026-11-16',
      days: req.days || 1,
      affected_classes: req.affected_classes || ['BMIT3173 Integrative Programming'],
      reason: req.reason || 'Medical consultation',
      proof_document: req.proof_document || 'supporting_doc.pdf',
      status: 'Pending',
      submitted_at: 'Just now',
      quota_balance_before: 4,
      quota_balance_after: 3,
    };
    const list = [newLeave, ...store.leaves.get()];
    store.leaves.set(list);
    return newLeave;
  },

  async updateLeaveStatus(
    id: string | number,
    status: 'Approved' | 'Rejected',
    reviewRemarks?: string
  ): Promise<LeaveRequest | void> {
    if (API_BASE_URL) {
      let targetId = typeof id === 'number' ? id : Number(id);
      if (!Number.isInteger(targetId) || targetId <= 0) {
        const list = await api.getLeaves();
        const found = list.find((l) => l.id === String(id) || l.reference_code === String(id));
        if (!found?.backend_id) {
          throw new Error('Unable to locate this leave application.');
        }
        targetId = found.backend_id;
      }

      const endpoint = status === 'Approved' ? 'approve' : 'reject';
      const body =
        status === 'Rejected'
          ? { review_remarks: (reviewRemarks || '').trim() || 'Rejected by Faculty Admin Office.' }
          : reviewRemarks
          ? { review_remarks: reviewRemarks }
          : {};

      const updated = await module3Request<BackendLeaveRecord>(`/leaves/${targetId}/${endpoint}`, {
        method: 'POST',
        body: JSON.stringify(body),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendLeave(updated);
    }

    const list = store.leaves.get();
    const item = list.find((l) => l.id === String(id));
    if (item) {
      item.status = status;
      item.approved_by = 'Faculty Admin Office';
      item.approved_at = new Date().toISOString();
      store.leaves.set([...list]);
    }
  },

  async cancelLeave(id: string | number, reviewRemarks?: string): Promise<LeaveRequest | void> {
    if (API_BASE_URL) {
      let targetId = typeof id === 'number' ? id : Number(id);
      if (!Number.isInteger(targetId) || targetId <= 0) {
        const list = await api.getLeaves();
        const found = list.find((l) => l.id === String(id) || l.reference_code === String(id));
        if (!found?.backend_id) {
          throw new Error('Unable to locate this leave application.');
        }
        targetId = found.backend_id;
      }

      const updated = await module3Request<BackendLeaveRecord>(`/leaves/${targetId}/cancel`, {
        method: 'POST',
        body: JSON.stringify(reviewRemarks ? { review_remarks: reviewRemarks } : {}),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendLeave(updated);
    }

    const list = store.leaves.get().map((l) =>
      l.id === String(id) ? { ...l, status: 'Cancelled' as const } : l
    );
    store.leaves.set(list);
  },

  async fetchLeaveAttachmentBlob(leaveId: number): Promise<{ url: string; mime: string }> {
    if (!API_BASE_URL) {
      throw new Error('Attachment preview is currently unavailable.');
    }

    const res = await apiRequest(`/leaves/${leaveId}/attachment`);

    const blob = await res.blob();
    return {
      url: URL.createObjectURL(blob),
      mime: blob.type || res.headers.get('Content-Type') || 'application/octet-stream',
    };
  },

  async getLeaveQuotas(academicTermId?: number): Promise<LeaveQuotaOverview> {
    if (API_BASE_URL) {
      const qs = buildQueryString({ academic_term_id: academicTermId });
      const raw = await module3Request<{
        effective_default_policy?: LeaveQuotaOverview['effective_default_policy'];
        data?: LeaveQuotaLedger[];
      }>(`/quotas${qs}`, {}, true);

      const defaultPolicy = raw?.effective_default_policy ?? {
        annual_limit: 10,
        medical_limit: 14,
        emergency_limit: 5,
        carry_forward_days: 0,
        academic_term_id: academicTermId ?? null,
      };
      const ledgers = Array.isArray(raw?.data) ? raw.data : Array.isArray(raw) ? (raw as LeaveQuotaLedger[]) : [];
      return {
        effective_default_policy: defaultPolicy,
        ledgers,
      };
    }

    const fallbackStudent = store.students.get()[0];
    return {
      effective_default_policy: {
        annual_limit: 10,
        medical_limit: 14,
        emergency_limit: 5,
        carry_forward_days: 0,
        academic_term_id: 1,
      },
      ledgers: [
        {
          id: 1,
          scope: 'student_ledger',
          student_id: 1,
          student: {
            id: 1,
            student_number: fallbackStudent?.id || '25WMR09801',
            name: fallbackStudent?.name || 'Lim Jia Wei',
          },
          academic_term_id: 1,
          academic_term_code: '2026-10',
          annual_limit: 10,
          medical_limit: 14,
          emergency_limit: 5,
          carry_forward_days: 0,
          effective_total_limit: 10,
          used_days: 10 - (fallbackStudent?.leave_balance ?? 4),
          pending_days: 0,
          remaining_days: fallbackStudent?.leave_balance ?? 4,
          utilization_percentage: 60,
          is_active: true,
        },
      ],
    };
  },

  async upsertLeaveQuotaPolicy(payload: {
    student_id?: number | null;
    academic_term_id?: number | null;
    annual_limit: number;
    medical_limit: number;
    emergency_limit: number;
    carry_forward_days?: number;
    is_active?: boolean;
    remarks?: string | null;
  }): Promise<LeaveQuotaLedger> {
    return module3Request<LeaveQuotaLedger>('/quotas/policies', {
      method: 'PUT',
      body: JSON.stringify(payload),
    });
  },

  async getReplacements(params?: {
    status?: string;
    course_offering_id?: number;
  }): Promise<ReplacementRequest[]> {
    if (API_BASE_URL) {
      const qs = buildQueryString({
        per_page: 100,
        ...(params ?? {}),
      });
      const res = await module3Request<{ data?: BackendReplacementRecord[] } | BackendReplacementRecord[]>(
        `/replacements${qs}`
      );
      const rows = Array.isArray(res) ? res : res?.data ?? [];
      return rows.map(mapBackendReplacement);
    }
    return store.replacements.get();
  },

  async getReplacementOptions(signal?: AbortSignal): Promise<ReplacementFormOptions> {
    if (API_BASE_URL) {
      return await module3Request<ReplacementFormOptions>('/replacements/options', { signal });
    }
    return {
      sessions: [],
      venues: store.venues.get().map((v, idx) => ({
        id: idx + 1,
        code: v.id,
        venue_type: v.type.toLowerCase().includes('lab') ? 'lab' : v.type.toLowerCase().includes('hall') ? 'hall' : 'classroom',
        capacity: v.capacity,
        access_type: 'all',
      })),
    };
  },

  async getReplacementAvailability(classSessionId: number, date: string, signal?: AbortSignal): Promise<ReplacementAvailability> {
    if (!Number.isSafeInteger(classSessionId) || classSessionId < 1 || !isReplacementDate(date)) {
      throw new Error('Select a class session and a valid replacement date.');
    }
    const query = new URLSearchParams({ class_session_id: String(classSessionId), date });
    const response = await apiRequest(`/venues/available?${query}`, { signal });
    const result = parseReplacementAvailability(await response.json());
    if (result.class_session_id !== classSessionId || result.date !== date) {
      throw new Error('Availability does not match the selected class and date. Please search again.');
    }
    return result;
  },

  async submitReplacement(req: Partial<ReplacementRequest> & { strict_conflict_check?: boolean }): Promise<ReplacementRequest> {
    if (API_BASE_URL) {
      const payload: Record<string, unknown> = {
        class_session_id: req.class_session_id,
        proposed_date: req.proposed_date,
        proposed_start_time: req.proposed_start_time,
        proposed_end_time: req.proposed_end_time,
        reason: req.reason,
      };
      if (req.proposed_venue_id) payload.proposed_venue_id = req.proposed_venue_id;
      if (req.strict_conflict_check !== undefined) payload.strict_conflict_check = req.strict_conflict_check;

      const created = await module3Request<BackendReplacementRecord>('/replacements', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendReplacement(created);
    }

    const newReq: ReplacementRequest = {
      id: `CR-2026-0${Math.floor(30 + Math.random() * 50)}`,
      course_code: req.course_code || 'BMIT3173',
      course_name: req.course_name || 'Integrative Programming',
      class_group: req.class_group || 'RSW G1',
      tutor: req.tutor || 'Dr. Ooi Jun Kang',
      original_date: req.original_date || '2026-11-20 (Friday 14:00 - 17:00)',
      proposed_date: req.proposed_date || '2026-11-22 (Sunday 10:00 - 13:00)',
      proposed_time_block: req.proposed_time_block || 'Morning (10:00 - 13:00)',
      venue: req.venue || 'CB102',
      reason: req.reason || 'Conference participation',
      status: 'Pending Approval',
      approved_by: 'Dean Office Review',
      student_notified: false,
    };
    const list = [newReq, ...store.replacements.get()];
    store.replacements.set(list);
    return newReq;
  },

  async updateReplacementStatus(
    id: string | number,
    status: 'Approved' | 'Rejected',
    reviewRemarks?: string
  ): Promise<ReplacementRequest | void> {
    if (API_BASE_URL) {
      let targetId = typeof id === 'number' ? id : Number(id);
      if (!Number.isInteger(targetId) || targetId <= 0) {
        const list = await api.getReplacements();
        const found = list.find((r) => r.id === String(id) || r.reference_code === String(id));
        if (!found?.backend_id) {
          throw new Error('Unable to locate this replacement request.');
        }
        targetId = found.backend_id;
      }

      const endpoint = status === 'Approved' ? 'approve' : 'reject';
      const body =
        status === 'Rejected'
          ? { review_remarks: (reviewRemarks || '').trim() || 'Rejected by Faculty Admin Office.' }
          : reviewRemarks
          ? { review_remarks: reviewRemarks }
          : {};

      const updated = await module3Request<BackendReplacementRecord>(`/replacements/${targetId}/${endpoint}`, {
        method: 'POST',
        body: JSON.stringify(body),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendReplacement(updated);
    }

    const list = store.replacements.get();
    const item = list.find((r) => r.id === String(id));
    if (item) {
      item.status = status;
      item.approved_by = 'Faculty Admin Office';
      item.student_notified = true;
      store.replacements.set([...list]);
    }
  },

  async cancelReplacement(id: string | number, reviewRemarks?: string): Promise<ReplacementRequest | void> {
    if (API_BASE_URL) {
      let targetId = typeof id === 'number' ? id : Number(id);
      if (!Number.isInteger(targetId) || targetId <= 0) {
        const list = await api.getReplacements();
        const found = list.find((r) => r.id === String(id) || r.reference_code === String(id));
        if (!found?.backend_id) {
          throw new Error('Unable to locate this replacement request.');
        }
        targetId = found.backend_id;
      }

      const updated = await module3Request<BackendReplacementRecord>(`/replacements/${targetId}/cancel`, {
        method: 'POST',
        body: JSON.stringify(reviewRemarks ? { review_remarks: reviewRemarks } : {}),
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return mapBackendReplacement(updated);
    }

    const list = store.replacements.get().map((r) =>
      r.id === String(id) ? { ...r, status: 'Cancelled' as const } : r
    );
    store.replacements.set(list);
  },

  async getBlockchainLogs(): Promise<BlockchainAuditLog[]> {
    return store.auditLogs.get();
  },

  async verifyHash(_hash: string): Promise<any> {
    return {
      verified: true,
      block: 18920412,
      block_confirmations: 42,
      network: 'Polygon PoS',
      merkle_root: '0x' + Array.from({ length: 64 }, () => Math.floor(Math.random() * 16).toString(16)).join(''),
      status: 'Cryptographically Intact',
      timestamp: new Date().toISOString(),
    };
  },

  // =========================================================================
  // Module 5: Notifications (/api/notifications/*)
  // =========================================================================
  async getNotificationPage(page: number, scope: 'mine' | 'all', eventType?: string, signal?: AbortSignal, perPage = 25) {
    const role = getActiveRole();
    const qs = buildQueryString({ page, per_page: perPage, scope: role === 'admin' ? scope : 'mine', event_type: eventType });
    const res = await apiJsonRequest<{ data: BackendNotificationRecord[]; meta: { last_page: number } }>(
      '/notifications' + qs, { signal }
    );
    if (!Array.isArray(res.data)) throw new Error('Notifications are unavailable.');
    return { items: res.data.map(record => mapNotificationRecord(record, role)), lastPage: res.meta?.last_page ?? 1 };
  },

  async getNotificationLeave(id: number, signal: AbortSignal): Promise<LeaveRequest> {
    return mapBackendLeave(await module3Request<BackendLeaveRecord>(`/leaves/${id}`, { signal }));
  },

  async getNotificationReplacement(id: number, signal: AbortSignal): Promise<ReplacementRequest> {
    return mapBackendReplacement(await module3Request<BackendReplacementRecord>(`/replacements/${id}`, { signal }));
  },

  async getNotifications(
    filter: string = 'all',
    options: { scope?: 'mine' | 'all' } = {}
  ): Promise<NotificationItem[]> {
    const role = getActiveRole();
    if (API_BASE_URL) {
      try {
        const qs = buildQueryString({
          per_page: 50,
          scope: options.scope === 'all' && role === 'admin' ? 'all' : undefined,
        });
        const res = await apiJsonRequest<{ status: string; data: BackendNotificationRecord[] }>(
          `/notifications${qs}`
        );
        const mapped = (res.data ?? []).map((record) => mapNotificationRecord(record, role));
        if (filter === 'all') return mapped;
        if (filter === 'parent') {
          return role === 'parent'
            ? mapped
            : mapped.filter(
                (n) =>
                  n.target_role === 'parent' ||
                  n.event_type === 'low_attendance_alert' ||
                  n.type === 'attendance_low'
              );
        }
        return mapped.filter((n) => n.type === filter || n.event_type === filter);
      } catch (err) {
        throw new Error(err instanceof Error ? `Unable to load notifications: ${err.message}` : 'Unable to load notifications.');
      }
    }

    const all = store.notifications.get();
    if (filter === 'all') return all;
    if (filter === 'parent') return all.filter((n) => n.target_role === 'parent');
    return all.filter((n) => n.type === filter);
  },

  async markNotificationRead(id: string | number): Promise<NotificationItem | void> {
    const numericId = typeof id === 'number' ? id : Number(id);
    if (API_BASE_URL && Number.isInteger(numericId) && numericId > 0) {
      const res = await apiJsonRequest<{ status: string; data: BackendNotificationRecord }>(
        `/notifications/${numericId}/read`,
        { method: 'PATCH' }
      );
      window.dispatchEvent(new Event('notifications-updated'));
      return mapNotificationRecord(res.data);
    }

    const all = store.notifications.get().map((n) => (n.id === String(id) ? { ...n, is_read: true } : n));
    store.notifications.set(all);
    window.dispatchEvent(new Event('notifications-updated'));
  },

  async markAllNotificationsRead(): Promise<void> {
    if (API_BASE_URL) {
      await apiJsonRequest<{ status: string; data: { updated_count: number } }>('/notifications/read-all', {
        method: 'POST',
      });
      window.dispatchEvent(new Event('notifications-updated'));
      return;
    }
    const all = store.notifications.get().map((n) => ({ ...n, is_read: true }));
    store.notifications.set(all);
    window.dispatchEvent(new Event('notifications-updated'));
  },

  async retryNotification(id: string | number): Promise<NotificationItem> {
    const numericId = typeof id === 'number' ? id : Number(id);
    if (!API_BASE_URL || !Number.isInteger(numericId) || numericId <= 0) {
      throw new Error('Email retry is currently unavailable.');
    }
    const res = await apiJsonRequest<{ status: string; data: BackendNotificationRecord }>(
      `/notifications/${numericId}/retry`,
      { method: 'POST' }
    );
    return mapNotificationRecord(res.data);
  },

  async dispatchNotification(payload: {
    recipient_user_id: number;
    event_type: string;
    subject: string;
    message: string;
    channel?: 'in_app' | 'email' | 'both';
    student_id?: number;
    course_offering_id?: number;
    academic_term_id?: number;
  }): Promise<NotificationItem> {
    const res = await apiJsonRequest<{ status: string; data: BackendNotificationRecord }>(
      '/notifications/dispatch',
      {
        method: 'POST',
        body: JSON.stringify(payload),
      }
    );
    return mapNotificationRecord(res.data);
  },

  // =========================================================================
  // Module 5: Parent Monitoring Portal (/api/parent/*)
  // =========================================================================
  async getParentStudents(): Promise<ParentLinkedStudent[]> {
    const res = await apiJsonRequest<{ status: string; data: ParentLinkedStudent[] }>('/parent/students');
    return res.data ?? [];
  },

  async getParentStudentOverview(studentId: number): Promise<ParentStudentOverview> {
    const res = await apiJsonRequest<{
      status: string;
      data: Omit<ParentStudentOverview, 'recent_alerts'> & {
        recent_alerts: BackendNotificationRecord[];
      };
    }>(`/parent/students/${studentId}/overview`);
    return {
      ...res.data,
      recent_alerts: (res.data.recent_alerts ?? []).map((record) =>
        mapNotificationRecord(record, 'parent')
      ),
    };
  },

  // =========================================================================
  // Module 4: Academic Analytics & Alert Policies (/api/analytics/*)
  // =========================================================================
  async getAnalytics(filters?: {
    academic_term_id?: number;
    faculty_id?: number;
    course_offering_id?: number;
    tutor_id?: number;
  }): Promise<AnalyticsSummary> {
    const fallback = store.analytics.get();
    const role = getActiveRole();

    // Backend enforces role:faculty_admin|tutor on /api/analytics/*
    if (API_BASE_URL && (role === 'admin' || role === 'tutor')) {
      try {
        const qs = buildQueryString(filters ?? {});
        const res = await apiJsonRequest<{ status: string; data: BackendAnalyticsOverviewPayload }>(
          `/analytics/overview${qs}`
        );
        return mapOverviewToAnalyticsSummary(res.data, fallback);
      } catch (err) {
        console.warn('AttendChain analytics unavailable.', err);
        return { ...fallback, source: 'unavailable', overall_turn_up_rate: 0, total_students_monitored: 0, barred_risk_students: 0, department_rates: {}, time_slot_breakdown: {}, monthly_trend: { labels: [], turn_up: [], late: [] }, critical_low_attendance_students: [] };
      }
    }
    return { ...fallback, source: API_BASE_URL ? 'unavailable' : 'demo' };
  },

  async getClassTurnUp(filters: { course_offering_id?: number; academic_term_id?: number } = {}, signal?: AbortSignal) {
    const query = buildQueryString({ ...filters, limit: 500 });
    const response = await apiJsonRequest<{ data: TurnUpReport }>(`/analytics/turn-up-rates${query}`, { signal });
    if (!Array.isArray(response.data?.rows) || response.data.data_status === 'unavailable') {
      throw new Error('Class attendance is currently unavailable.');
    }
    return {
      rows: response.data.rows,
      total: response.data.summary?.total_classes ?? response.data.rows.length,
      demo: response.data.data_status === 'demo',
    };
  },

  async getAnalyticsFilters(): Promise<{
    terms: Array<{ id: number; code: string; start_date?: string; end_date?: string }>;
    faculties: Array<{ id: number; code: string; name: string }>;
    tutors: Array<{ id: number; name: string }>;
    course_offerings: Array<{
      id: number;
      offering_code: string;
      academic_term_id?: number;
      course_code?: string;
      course_name?: string;
      course?: { id?: number; code?: string; name?: string };
      academic_term?: { id?: number; code?: string };
    }>;
  }> {
    const res = await apiJsonRequest<{
      status: string;
      data: {
        terms: Array<{ id: number; code: string; start_date?: string; end_date?: string }>;
        faculties: Array<{ id: number; code: string; name: string }>;
        tutors?: Array<{ id: number; name: string }>;
        course_offerings: Array<{
          id: number;
          offering_code: string;
          academic_term_id?: number;
          course_code?: string;
          course_name?: string;
          course?: { id?: number; code?: string; name?: string };
          academic_term?: { id?: number; code?: string };
        }>;
      };
    }>('/analytics/filters');
    return { ...res.data, tutors: res.data.tutors ?? [] };
  },

  async getAlertPolicies(): Promise<{
    effective_global_policy: AlertPolicyConfig;
    policies: AlertPolicyConfig[];
  }> {
    const res = await apiJsonRequest<{
      status: string;
      effective_global_policy: AlertPolicyConfig;
      data: AlertPolicyConfig[];
    }>('/analytics/policies');
    return {
      effective_global_policy: res.effective_global_policy,
      policies: res.data ?? [],
    };
  },

  async updateAlertPolicy(payload: {
    academic_term_id: number | null;
    min_attendance_percentage: number;
    late_warning_threshold: number;
    alert_cooldown_days: number;
    is_active?: boolean;
  }): Promise<AlertPolicyConfig> {
    const res = await apiJsonRequest<{ status: string; data: AlertPolicyConfig }>('/analytics/policies', {
      method: 'PUT',
      body: JSON.stringify(payload),
    });
    return res.data;
  },

  async triggerLowAttendanceAlerts(payload: {
    student_id?: number;
    course_offering_id?: number;
    academic_term_id?: number;
    force?: boolean;
  } = {}): Promise<AlertTriggerResult> {
    const res = await apiJsonRequest<{ status: string; data: AlertTriggerResult }>(
      '/analytics/low-attendance/notify',
      {
        method: 'POST',
        body: JSON.stringify(payload),
      }
    );
    return res.data;
  },

  async exportAnalyticsCsv(
    strategy: 'turn_up' | 'low_attendance' | 'leave_trends' = 'low_attendance',
    filters?: {
      academic_term_id?: number;
      faculty_id?: number;
      course_offering_id?: number;
      tutor_id?: number;
    }
  ): Promise<string> {
    if (!API_BASE_URL) {
      throw new Error('Report export is currently unavailable.');
    }

    const qs = buildQueryString({
      strategy,
      ...(filters ?? {}),
    });
    const res = await apiRequest(`/analytics/export${qs}`, { headers: { Accept: 'text/csv' } });

    const blob = await res.blob();
    const disposition = res.headers.get('Content-Disposition') || '';
    const match = disposition.match(/filename="?([^";]+)"?/i);
    const filename =
      match?.[1] || `attendchain_${strategy}_${new Date().toISOString().slice(0, 10)}.csv`;

    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(objectUrl);

    return filename;
  },
};
