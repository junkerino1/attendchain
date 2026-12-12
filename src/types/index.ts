/**
 * Module 4: Academic Analytics & Master TypeScript Data Models
 * Course: BMIT3173 Integrative Programming (TAR UMT)
 */

export type UserRole = 'admin' | 'tutor' | 'student' | 'parent';

export interface RoleProfile {
  name: string;
  sub: string;
  code: string;
  avatar: string;
}

export interface Tutor {
  id: string;
  name: string;
  email: string;
  faculty: string;
  department: string;
  avatar: string;
}

export interface Venue {
  id: string;
  name: string;
  type: string;
  capacity: number;
  status: string;
}

export interface Course {
  code: string;
  name: string;
  credit_hours: number;
  faculty: string;
  programme: string;
  tutor: string;
  enrolled_count: number;
  classes: string[];
  turn_up_rate: number;
}

export interface Student {
  id: string;
  name: string;
  programme: string;
  year_sem: string;
  email: string;
  attendance_rate: number;
  status: string;
  parent_linked: boolean;
  parent_name: string | null;
  parent_email: string | null;
  leave_balance: number;
}

export interface TimetableSlot {
  slot_id?: number;
  is_locked?: boolean;
  class_id?: number;
  class_code?: string;
  tutor_number?: string | null;
  academic_groups?: string[];
  session_id?: number;
  date?: string;
  week?: number;
  starts_at?: string;
  ends_at?: string;
  cancellation_reason?: string;
  replacement_for_session_id?: number | null;
  id: string;
  day: string;
  day_idx: number;
  time_block: string;
  start_time: string;
  end_time: string;
  course_code: string;
  course_name: string;
  type: string;
  venue: string;
  tutor: string;
  group: string;
  color: string;
  status: string;
}

export interface AttendanceRosterItem {
  id: string;
  name: string;
  status: 'Present' | 'Late' | 'Absent';
  check_in_time: string;
  method: string;
  verified: boolean;
  hash: string;
}

export interface AttendanceSession {
  id: string;
  course_code: string;
  course_name: string;
  class_group: string;
  venue: string;
  date: string;
  time: string;
  tutor: string;
  is_active: boolean;
  qr_secret: string;
  qr_expires_in: number;
  total_students: number;
  present_count: number;
  late_count: number;
  absent_count: number;
  roster: AttendanceRosterItem[];
}

export interface LeaveRequest {
  id: string;
  backend_id?: number;
  reference_code?: string;
  student_id: string;
  student_db_id?: number;
  student_name: string;
  programme: string;
  leave_type: string;
  leave_type_code?: string;
  course_offering_id?: number | null;
  course_code?: string | null;
  course_name?: string | null;
  class_session_id?: number | null;
  start_date: string;
  end_date: string;
  days: number;
  affected_classes: string[];
  reason: string;
  proof_document: string;
  attachment_reference?: string | null;
  has_attachment_file?: boolean;
  attachment_mime?: string | null;
  status: 'Pending' | 'Approved' | 'Rejected' | 'Cancelled';
  submitted_at: string;
  approved_by?: string;
  approved_at?: string;
  rejection_reason?: string;
  review_remarks?: string | null;
  available_transitions?: {
    can_approve: boolean;
    can_reject: boolean;
    can_cancel: boolean;
  };
  quota_balance_before: number;
  quota_balance_after: number;
}

export interface LeaveQuotaLedger {
  id: number;
  scope: 'term_policy' | 'student_ledger';
  student_id: number | null;
  student?: {
    id: number;
    student_number: string;
    name: string;
  } | null;
  academic_term_id: number | null;
  academic_term_code: string;
  annual_limit: number;
  medical_limit: number;
  emergency_limit: number;
  carry_forward_days: number;
  effective_total_limit: number;
  used_days: number;
  pending_days: number;
  remaining_days: number;
  medical_used_days?: number;
  medical_pending_days?: number;
  medical_remaining_days?: number;
  emergency_used_days?: number;
  emergency_pending_days?: number;
  emergency_remaining_days?: number;
  utilization_percentage: number;
  is_active: boolean;
  remarks?: string | null;
}

export interface LeaveQuotaOverview {
  effective_default_policy: {
    annual_limit: number;
    medical_limit: number;
    emergency_limit: number;
    carry_forward_days: number;
    academic_term_id: number | null;
  };
  ledgers: LeaveQuotaLedger[];
}

export interface LeaveFormOptions {
  student: {
    id: number;
    student_number: string;
    name: string;
  } | null;
  leave_types: Array<{ value: string; label: string }>;
  course_offerings: Array<{
    id: number;
    offering_code: string;
    course_code: string;
    course_name: string;
    academic_term_id: number;
    academic_term_code: string;
  }>;
  academic_terms: Array<{
    id: number;
    code: string;
    start_date: string;
    end_date: string;
  }>;
}

export interface ReplacementFormOptions {
  sessions: Array<{
    id: number;
    session_date: string;
    start_time: string;
    end_time: string;
    status: string;
    course_offering_id: number | null;
    course_code: string;
    course_name: string;
    class_code: string;
    class_type: string;
    tutor_id: number | null;
    tutor_name: string;
    venue_id: number | null;
    venue_code: string;
  }>;
  venues: Array<{
    id: number;
    code: string;
    venue_type: string;
    capacity: number;
    access_type: string;
  }>;
}

export interface ReplacementRequest {
  id: string;
  backend_id?: number;
  reference_code?: string;
  class_session_id?: number;
  replacement_session_id?: number | null;
  course_offering_id?: number | null;
  course_code: string;
  course_name: string;
  class_group: string;
  tutor: string;
  original_date: string;
  proposed_date: string;
  proposed_time_block: string;
  proposed_start_time?: string;
  proposed_end_time?: string;
  proposed_venue_id?: number | null;
  venue: string;
  reason: string;
  status: 'Approved' | 'Pending Approval' | 'Rejected' | 'Cancelled';
  approved_by: string;
  review_remarks?: string | null;
  has_venue_conflict?: boolean;
  has_tutor_conflict?: boolean;
  available_transitions?: {
    can_approve: boolean;
    can_reject: boolean;
    can_cancel: boolean;
  };
  student_notified: boolean;
}

export interface BlockchainAuditLog {
  id: string;
  timestamp: string;
  actor_id: string;
  actor_name: string;
  actor_role: string;
  action_type: string;
  target_student_id: string;
  target_student_name: string;
  course_code: string;
  class_group: string;
  block_number: number;
  blockchain_network: string;
  tx_hash: string;
  sha256_hash: string;
  immutable_status: string;
  ses_receipt_id: string;
  raw_diff: Record<string, any>;
  ai_summary: string;
}

export interface NotificationItem {
  leave_request_id?: number | null;
  class_replacement_request_id?: number | null;
  course_offering_id?: number | null;
  student_id?: number | null;
  id: string;
  backend_id?: number;
  recipient_user_id?: number;
  recipient_email?: string | null;
  type: string;
  event_type?: string;
  category: string;
  title: string;
  message: string;
  timestamp: string;
  is_read: boolean;
  urgency: 'danger' | 'warning' | 'info' | 'success' | 'neutral';
  status?: 'pending' | 'sent' | 'failed';
  error_message?: string | null;
  target_role: string;
  link: string;
}

export interface CriticalStudent {
  id: string;
  student_db_id?: number;
  course_offering_id?: number;
  academic_term_id?: number;
  name: string;
  course: string;
  tutor: string;
  attendance: number;
  status: string;
  absent_count: number;
  late_count?: number;
  cooldown_active?: boolean;
  risk_level?: string;
  total_sessions?: number;
}

export interface AlertPolicyConfig {
  id?: number;
  academic_term_id: number | null;
  academic_term_code?: string | null;
  min_attendance_percentage: number;
  late_warning_threshold: number;
  alert_cooldown_days: number;
  is_active?: boolean;
  updated_at?: string | null;
}

export interface AlertTriggerResult {
  evaluated_at_risk: number;
  notifications_created: number;
  skipped_cooldown: number;
  details: Array<{
    student_id: number;
    student_number: string;
    course_offering_id: number;
    course_code: string;
    attendance_percentage: number;
    skipped_cooldown: boolean;
    notification_ids: number[];
  }>;
}

export interface ParentLinkedStudent {
  id: number;
  student_number: string;
  name: string;
  email: string | null;
  programme_code: string | null;
  faculty_code: string | null;
  intake_code: string | null;
}

export interface ParentStudentOverview {
  student: {
    id: number;
    student_number: string;
    name: string;
    email: string | null;
    programme_code: string | null;
    programme_name: string | null;
    faculty_code: string | null;
    intake_code: string | null;
  };
  policy: AlertPolicyConfig;
  attendance_status: 'available' | 'empty' | 'unavailable' | 'demo';
  overall_attendance_percentage: number | null;
  is_below_threshold: boolean | null;
  course_attendance: Array<{
    course_offering_id: number;
    offering_code: string;
    course_code: string;
    course_name: string;
    academic_term_id: number;
    academic_term_code: string;
    total_sessions: number;
    present_count: number;
    late_count: number;
    absent_count: number;
    excused_count: number;
    attendance_percentage: number | null;
  }>;
  recent_sessions: Array<{
    session_id: number;
    course_code: string;
    course_name: string;
    class_code: string;
    class_type: string;
    venue_code: string;
    session_date: string;
    starts_at: string;
    ends_at: string;
    status: string;
    attendance_status: string;
  }>;
  weekly_timetable: Array<{
    slot_id: number;
    academic_term_code?: string;
    course_code: string;
    course_name: string;
    class_code: string;
    class_type: string;
    teacher_name: string;
    venue_code: string;
    day_of_week: number;
    start_time: string;
    end_time: string;
  }>;
  leave_overview: {
    source: string;
    quota: { annual_limit: number; used: number; remaining: number };
    requests: Array<{
      leave_type: string;
      start_date: string;
      end_date: string;
      reason: string;
      status: string;
    }>;
  };
  recent_alerts: NotificationItem[];
  data_sources: Record<string, string>;
}

export interface LeaveTrendsCourseRow {
  course_offering_id: number;
  offering_code: string;
  course_code: string;
  course_name: string;
  term_code: string;
  leave_requests_total: number;
  leave_approved: number;
  leave_rejected: number;
  leave_pending: number;
  replacement_requests_total: number;
  replacement_approved: number;
  replacement_pending: number;
}

export interface LeaveTrendsSummary {
  total_leaves: number;
  approved_leaves: number;
  pending_leaves: number;
  rejected_leaves: number;
  approval_rate: number;
  avg_quota_utilization_pct: number;
  total_replacements: number;
  approved_replacements: number;
  pending_replacements: number;
  replacement_approval_rate: number;
  data_status?: 'available' | 'empty' | 'unavailable' | 'demo';
  source?: string;
  monthly_labels: string[];
  monthly_leave_requests: number[];
  monthly_replacements: number[];
  by_course: LeaveTrendsCourseRow[];
}

export interface AnalyticsSummary {
  overall_turn_up_rate: number;
  total_students_monitored: number;
  barred_risk_students: number;
  pending_leave_requests: number;
  pending_replacements: number;
  blockchain_verified_actions: number;
  department_rates: Record<string, number>;
  time_slot_breakdown: Record<string, { turn_up: number; late_rate: number }>;
  monthly_trend: {
    labels: string[];
    turn_up: number[];
    late: number[];
  };
  critical_low_attendance_students: CriticalStudent[];
  active_policy?: AlertPolicyConfig;
  leave_trends_summary?: LeaveTrendsSummary;
  source?: string;
}

