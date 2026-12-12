import type { TimetableSlot } from '../types';

export type TimetableState = 'draft' | 'active' | 'archived';
export interface TimetableVersion {
  id: number;
  term: string;
  version: number;
  state: TimetableState;
  created_at: string | number | null;
}
export interface TimetableFilters {
  classes: { id: number; code: string; type: string; course_code: string }[];
  tutors: { tutor_number: string; name: string }[];
  academic_groups: { id: number; code: string; academic_level: string; programme: string; faculty: string }[];
}
export interface TimetableResult extends TimetableVersion {
  slots: TimetableSlot[];
  filters: TimetableFilters;
  view: 'weekly' | 'calendar';
  is_preview: boolean;
  week?: number;
  total_weeks?: number;
  week_start?: string;
  week_end?: string;
  holidays: { id: number; date: string; reason: string }[];
}
const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const invalid = (): never => { throw new Error('The timetable response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();
const integer = (value: unknown): number => typeof value === 'number' && Number.isSafeInteger(value) && value > 0 ? value : invalid();
const array = (value: unknown): unknown[] => Array.isArray(value) ? value : invalid();
const time = (value: unknown): string => {
  const result = text(value);
  return /^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(result) ? result.slice(0, 5) : invalid();
};
const envelope = (value: unknown) => {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve the timetable.');
  return object(response.data);
};
const metadata = (value: unknown): TimetableVersion => {
  const item = object(value);
  if (!['draft', 'active', 'archived'].includes(String(item.state))) return invalid();
  const created = item.created_at;
  if (created != null && typeof created !== 'string' && typeof created !== 'number') return invalid();
  return { id: integer(item.id), term: text(item.term), version: integer(item.version), state: item.state as TimetableState, created_at: created ?? null };
};
export function parseTimetableVersions(value: unknown): TimetableVersion[] {
  return array(envelope(value).timetables).map(metadata);
}
const group = (value: unknown): TimetableFilters['academic_groups'][number] => {
  const item = object(value);
  return { id: integer(item.id), code: text(item.code), academic_level: text(item.academic_level), programme: text(item.programme), faculty: text(item.faculty) };
};
const unique = <T,>(values: T[], key: (value: T) => string | number): T[] => [...new Map(values.map((item) => [key(item), item])).values()];
const dateOnly = (value: unknown): string => {
  const result = text(value);
  return /^\d{4}-\d{2}-\d{2}$/.test(result) && Number.isFinite(Date.parse(result)) ? result : invalid();
};
const detail = (value: unknown, personal = false): TimetableResult => {
  const item = object(value);
  const version = metadata(item);
  const groups: TimetableFilters['academic_groups'] = [];
  const view = item.view ?? (personal ? 'calendar' : 'weekly');
  if (view !== 'weekly' && view !== 'calendar' || personal && view !== 'calendar') return invalid();
  const sessions = view === 'calendar';
  const calendar = sessions ? {
    week: integer(item.week), total_weeks: integer(item.total_weeks),
    week_start: dateOnly(item.week_start), week_end: dateOnly(item.week_end),
    is_preview: typeof item.is_preview === 'boolean' ? item.is_preview : invalid(),
    holidays: array(item.holidays).map((value) => { const holiday = object(value); return {
      id: integer(holiday.id), date: dateOnly(holiday.date), reason: text(holiday.reason),
    }; }),
  } : { is_preview: false, holidays: [] };
  if (calendar.week != null && (calendar.week > calendar.total_weeks! || calendar.week_start! > calendar.week_end!)) return invalid();
  if (calendar.week_start && Date.parse(calendar.week_end!) - Date.parse(calendar.week_start) > 6 * 86_400_000) return invalid();
  if (calendar.is_preview && version.state !== 'draft' || personal && calendar.is_preview) return invalid();
  const slots = array(sessions ? item.sessions : item.slots).map((value, index): TimetableSlot => {
    const slot = object(value);
    const day = integer(slot.day_of_week);
    if (day > 7) return invalid();
    const start = time(slot.start_time), end = time(slot.end_time);
    if (end <= start) return invalid();
    const academicGroups = array(slot.academic_groups ?? (sessions ? [] : undefined)).map(group);
    groups.push(...academicGroups);
    const classType = text(slot.class_type);
    const tutorNumber = slot.tutor_number == null ? null : text(slot.tutor_number);
    if (sessions && (slot.week !== calendar.week || dateOnly(slot.date) < calendar.week_start! || dateOnly(slot.date) > calendar.week_end!)) return invalid();
    return {
      id: `${version.id}-${sessions ? (slot.session_id == null && calendar.is_preview ? `preview-${calendar.week}-${index}` : 'session-' + integer(slot.session_id)) : integer(slot.slot_id)}`,
      slot_id: sessions ? undefined : integer(slot.slot_id),
      session_id: slot.session_id == null ? undefined : integer(slot.session_id),
      week: sessions ? integer(slot.week) : undefined,
      date: sessions ? dateOnly(slot.date) : undefined,
      starts_at: sessions ? text(slot.starts_at) : undefined,
      ends_at: sessions ? text(slot.ends_at) : undefined,
      cancellation_reason: slot.cancellation_reason == null ? undefined : text(slot.cancellation_reason),
      replacement_for_session_id: slot.replacement_for_session_id == null ? null : integer(slot.replacement_for_session_id),
      is_locked: sessions ? undefined : slot.is_locked == null ? false : typeof slot.is_locked === 'boolean' ? slot.is_locked : invalid(),
      class_id: slot.class_id == null && sessions ? undefined : integer(slot.class_id), class_code: text(slot.class_code),
      tutor_number: tutorNumber, academic_groups: academicGroups.map((item) => item.code),
      day: DAYS[day - 1], day_idx: day, start_time: start, end_time: end,
      time_block: Number(start.slice(0, 2)) < 12 ? 'Morning' : Number(start.slice(0, 2)) < 18 ? 'Afternoon' : 'Evening',
      course_code: text(slot.course_code), course_name: text(slot.course_name),
      type: classType.charAt(0).toUpperCase() + classType.slice(1),
      venue: slot.venue_code == null ? 'Not assigned' : text(slot.venue_code),
      tutor: slot.tutor_name == null ? 'Not assigned' : text(slot.tutor_name),
      group: text(slot.class_code), color: 'blue', status: slot.status == null ? 'Scheduled' : text(slot.status),
    };
  }).sort((a, b) => a.day_idx - b.day_idx || a.start_time.localeCompare(b.start_time));
  const raw = item.filters == null ? null : object(item.filters);
  const filters: TimetableFilters = raw ? {
    classes: array(raw.classes).map((value) => { const item = object(value); return {
      id: integer(item.id), code: text(item.code), type: text(item.type), course_code: text(item.course_code),
    }; }),
    tutors: array(raw.tutors).map((value) => { const item = object(value); return { tutor_number: text(item.tutor_number), name: text(item.name) }; }),
    academic_groups: array(raw.academic_groups).map(group),
  } : {
    classes: unique(slots.flatMap((slot) => slot.class_id == null ? [] : [{ id: slot.class_id, code: slot.class_code!, type: slot.type, course_code: slot.course_code }]), (item) => item.id),
    tutors: unique(slots.flatMap((slot) => slot.tutor_number ? [{ tutor_number: slot.tutor_number, name: slot.tutor }] : []), (item) => item.tutor_number),
    academic_groups: unique(groups, (item) => item.id),
  };
  return { ...version, slots, filters, view, ...calendar };
};
export function parseTimetableDetail(value: unknown): TimetableResult {
  return detail(envelope(value).timetable);
}
/** The personal endpoints may return one active timetable or an array of scoped timetables. */
export function parsePersonalTimetables(value: unknown): TimetableResult[] {
  const data = envelope(value);
  if ('timetable' in data) return data.timetable == null ? [] : [detail(data.timetable, true)];
  return array(data.timetables).map((item) => detail(item, true));
}
export function parseLinkedStudentTimetables(value: unknown) {
  const timetables = parsePersonalTimetables(value);
  const data = envelope(value);
  const calendar = data.calendar == null ? null : object(data.calendar);
  const totalWeeks = calendar ? integer(calendar.total_weeks) : timetables[0]?.total_weeks ?? 1;
  const currentWeek = calendar ? integer(calendar.current_week) : resolveCurrentTeachingWeek(timetables);
  if (currentWeek > totalWeeks) return invalid();
  return { timetables, totalWeeks, currentWeek };
}

export function todayMalaysiaDate(now: Date = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kuala_Lumpur',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(now);
}

/** Resolve the teaching week matching today's date, clamped to [1, total_weeks]. */
export function resolveCurrentTeachingWeek(
  timetables: TimetableResult[],
  todayYmd: string = todayMalaysiaDate(),
): number {
  const calendar = timetables.find(
    (item) => item.week != null && item.total_weeks != null && Boolean(item.week_start),
  );
  if (!calendar?.week || !calendar.total_weeks || !calendar.week_start) return 1;
  const refMs = Date.parse(`${calendar.week_start}T00:00:00Z`);
  const todayMs = Date.parse(`${todayYmd}T00:00:00Z`);
  if (!Number.isFinite(refMs) || !Number.isFinite(todayMs)) return 1;
  const weekOffset = Math.floor((todayMs - refMs) / (7 * 86_400_000));
  return Math.min(calendar.total_weeks, Math.max(1, calendar.week + weekOffset));
}
export interface TimetableSelection { classId?: string; tutor?: string; academicGroup?: string }
export function filterTimetableSlots(slots: TimetableSlot[], selection: TimetableSelection): TimetableSlot[] {
  return slots.filter((slot) => (!selection.classId || String(slot.class_id) === selection.classId)
    && (!selection.tutor || slot.tutor_number === selection.tutor)
    && (!selection.academicGroup || slot.academic_groups?.includes(selection.academicGroup)));
}
export function timetableCreatedAt(value: TimetableVersion['created_at']): string {
  if (value == null || value === '') return '—';
  const numeric = typeof value === 'number' || /^\d+$/.test(value);
  const date = numeric ? new Date(Number(value) * (Math.abs(Number(value)) < 100_000_000_000 ? 1000 : 1)) : new Date(value);
  return Number.isFinite(date.getTime()) ? new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kuala_Lumpur', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true,
  }).format(date) : '—';
}
