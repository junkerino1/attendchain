import type { TimetableSlot } from '../types';

export interface TimetableResult {
  term: string;
  version: number;
  state: string;
  slots: TimetableSlot[];
}

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const invalid = (): never => { throw new Error('The timetable response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();
const time = (value: unknown): string => {
  const result = text(value);
  if (!/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(result)) return invalid();
  return result.slice(0, 5);
};

/** Adapts the API envelope and slot names to the existing grid/list template. */
export function parseTimetables(value: unknown): TimetableResult[] {
  const response = object(value);
  if (response.success !== true) {
    throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve the timetable.');
  }
  const timetables = object(response.data).timetables;
  if (!Array.isArray(timetables)) return invalid();
  return timetables.map((value, timetableIndex) => {
    const timetable = object(value);
    const term = text(timetable.term);
    const state = text(timetable.state);
    const version = timetable.version;
    const datedSessions = 'sessions' in timetable;
    const source = datedSessions ? timetable.sessions : timetable.slots;
    if (typeof version !== 'number' || !Number.isInteger(version) || !Array.isArray(source)) return invalid();
    const slots = source.map((value, slotIndex): TimetableSlot => {
      const slot = object(value);
      const day = slot.day_of_week;
      if (typeof day !== 'number' || !Number.isInteger(day) || day < 1 || day > 7) return invalid();
      const start = time(slot.start_time);
      const end = time(slot.end_time);
      if (end <= start) return invalid();
      const classType = text(slot.class_type);
      const hour = Number(start.slice(0, 2));
      let session: Pick<TimetableSlot, 'session_id' | 'week' | 'date' | 'replacement_for_session_id'> = {};
      let status = 'Scheduled';
      if (datedSessions) {
        const { session_id, week, date, replacement_for_session_id } = slot;
        if (typeof session_id !== 'number' || !Number.isInteger(session_id) || session_id <= 0 ||
            typeof week !== 'number' || !Number.isInteger(week) || week <= 0 ||
            typeof date !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(date) ||
            !Number.isFinite(Date.parse(`${date}T00:00:00Z`)) ||
            (replacement_for_session_id != null &&
              (typeof replacement_for_session_id !== 'number' || !Number.isInteger(replacement_for_session_id)))) return invalid();
        const state = text(slot.status).toLowerCase();
        if (!['scheduled', 'completed', 'cancelled', 'replacement'].includes(state)) return invalid();
        status = state.charAt(0).toUpperCase() + state.slice(1);
        session = { session_id, week, date, replacement_for_session_id: replacement_for_session_id ?? null };
      }
      return {
        ...session,
        id: `${term}-${version}-${timetableIndex}-${slotIndex}`,
        day: DAYS[day - 1], day_idx: day,
        time_block: hour < 12 ? 'Morning' : hour < 18 ? 'Afternoon' : 'Evening',
        start_time: start, end_time: end,
        course_code: text(slot.course_code), course_name: text(slot.course_name),
        type: classType.charAt(0).toUpperCase() + classType.slice(1),
        venue: text(slot.venue_code), tutor: text(slot.tutor_name),
        group: text(slot.class_code), color: 'blue', status,
      };
    });
    slots.sort((a, b) => (a.week ?? 0) - (b.week ?? 0) || a.day_idx - b.day_idx || a.start_time.localeCompare(b.start_time));
    return { term, version, state, slots };
  });
}

/** Available teaching weeks come from the actual returned sessions. */
export function timetableWeeks(timetables: TimetableResult[]): number[] {
  return [...new Set(timetables.flatMap((timetable) => timetable.slots.flatMap((slot) =>
    slot.week === undefined ? [] : [slot.week])))].sort((a, b) => a - b);
}

export function timetablesForWeek(timetables: TimetableResult[], week: string): TimetableResult[] {
  return timetables.map((timetable) => ({
    ...timetable,
    slots: timetable.slots.filter((slot) => slot.week === undefined || slot.week === Number(week)),
  })).filter((timetable) => timetable.slots.length > 0);
}
