export interface ReplacementVenue {
  id: number;
  code: string;
  venue_type: string;
  capacity: number;
}

export interface ReplacementPlacement {
  start_time: string;
  end_time: string;
  venues: ReplacementVenue[];
}

export interface ReplacementAvailability {
  class_session_id: number;
  course_code: string;
  class_type: string;
  tutor_number: string;
  date: string;
  duration_minutes: number;
  interval_minutes: number;
  academic_groups: string[];
  options: ReplacementPlacement[];
  reason: string | null;
}

export function isReplacementDate(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(value + 'T00:00:00Z');
  return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

export function isAfterOriginalClass(date: string, originalDate: string): boolean {
  const original = originalDate.slice(0, 10);
  return isReplacementDate(date) && isReplacementDate(original) && date > original;
}

export function earliestReplacementDate(originalDate: string): string | undefined {
  const original = originalDate.slice(0, 10);
  if (!isReplacementDate(original)) return undefined;
  const next = new Date(original + 'T00:00:00Z');
  next.setUTCDate(next.getUTCDate() + 1);
  return next.toISOString().slice(0, 10);
}

export function parseReplacementAvailability(value: unknown): ReplacementAvailability {
  const invalid = (): never => { throw new Error('The replacement availability response is invalid. Please try again.'); };
  const object = (item: unknown): Record<string, unknown> =>
    item !== null && typeof item === 'object' && !Array.isArray(item) ? item as Record<string, unknown> : invalid();
  const text = (item: unknown): string => typeof item === 'string' && item.trim() ? item : invalid();
  const integer = (item: unknown, minimum = 1): number =>
    typeof item === 'number' && Number.isSafeInteger(item) && item >= minimum ? item : invalid();
  const list = (item: unknown): unknown[] => Array.isArray(item) ? item : invalid();
  const time = (item: unknown): string => {
    const result = text(item);
    return /^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(result) ? result.slice(0, 5) : invalid();
  };
  const envelope = object(value);
  if (envelope.success !== true) throw new Error(typeof envelope.message === 'string' ? envelope.message : 'Could not load replacement availability.');
  const data = object(envelope.data);
  const date = text(data.date);
  if (!isReplacementDate(date)) return invalid();
  return {
    class_session_id: integer(data.class_session_id), course_code: text(data.course_code),
    class_type: text(data.class_type), tutor_number: text(data.tutor_number), date,
    duration_minutes: integer(data.duration_minutes), interval_minutes: integer(data.interval_minutes),
    academic_groups: list(data.academic_groups).map(text),
    reason: data.reason == null ? null : text(data.reason),
    options: list(data.options).map((item) => {
      const option = object(item);
      const start_time = time(option.start_time), end_time = time(option.end_time);
      if (end_time <= start_time) return invalid();
      return { start_time, end_time, venues: list(option.venues).map((item) => {
        const venue = object(item);
        return { id: integer(venue.id), code: text(venue.code), venue_type: text(venue.venue_type), capacity: integer(venue.capacity, 0) };
      }) };
    }),
  };
}

export const placementKey = (placement: ReplacementPlacement) => `${placement.start_time}-${placement.end_time}`;

export function replacementTime(value: string): string {
  const [hours, minutes] = value.split(':');
  const hour = Number(hours);
  return `${hour % 12 || 12}:${minutes} ${hour < 12 ? 'AM' : 'PM'}`;
}

export function replacementDate(value: string): string {
  const date = value.slice(0, 10);
  if (!isReplacementDate(date)) return value || 'Not assigned';
  return new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })
    .format(new Date(date + 'T00:00:00Z'));
}
