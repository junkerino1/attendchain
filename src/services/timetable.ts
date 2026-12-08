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
const detail = (value: unknown): TimetableResult => {
  const item = object(value);
  const version = metadata(item);
  const groups: TimetableFilters['academic_groups'] = [];
  const slots = array(item.slots).map((value): TimetableSlot => {
    const slot = object(value);
    const day = integer(slot.day_of_week);
    if (day > 7) return invalid();
    const start = time(slot.start_time), end = time(slot.end_time);
    if (end <= start) return invalid();
    const academicGroups = array(slot.academic_groups).map(group);
    groups.push(...academicGroups);
    const classType = text(slot.class_type);
    const tutorNumber = slot.tutor_number == null ? null : text(slot.tutor_number);
    return {
      id: `${version.id}-${integer(slot.slot_id)}`, slot_id: integer(slot.slot_id),
      is_locked: slot.is_locked == null ? false : typeof slot.is_locked === 'boolean' ? slot.is_locked : invalid(),
      class_id: integer(slot.class_id), class_code: text(slot.class_code),
      tutor_number: tutorNumber, academic_groups: academicGroups.map((item) => item.code),
      day: DAYS[day - 1], day_idx: day, start_time: start, end_time: end,
      time_block: Number(start.slice(0, 2)) < 12 ? 'Morning' : Number(start.slice(0, 2)) < 18 ? 'Afternoon' : 'Evening',
      course_code: text(slot.course_code), course_name: text(slot.course_name),
      type: classType.charAt(0).toUpperCase() + classType.slice(1),
      venue: slot.venue_code == null ? 'Not assigned' : text(slot.venue_code),
      tutor: slot.tutor_name == null ? 'Not assigned' : text(slot.tutor_name),
      group: text(slot.class_code), color: 'blue', status: 'Scheduled',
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
    classes: unique(slots.map((slot) => ({ id: slot.class_id!, code: slot.class_code!, type: slot.type, course_code: slot.course_code })), (item) => item.id),
    tutors: unique(slots.flatMap((slot) => slot.tutor_number ? [{ tutor_number: slot.tutor_number, name: slot.tutor }] : []), (item) => item.tutor_number),
    academic_groups: unique(groups, (item) => item.id),
  };
  return { ...version, slots, filters };
};
export function parseTimetableDetail(value: unknown): TimetableResult {
  return detail(envelope(value).timetable);
}
/** The personal endpoints may return one active timetable or an array of scoped timetables. */
export function parsePersonalTimetables(value: unknown): TimetableResult[] {
  const data = envelope(value);
  if ('timetable' in data) return data.timetable == null ? [] : [detail(data.timetable)];
  return array(data.timetables).map(detail);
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
