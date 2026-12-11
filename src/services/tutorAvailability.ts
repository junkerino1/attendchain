export interface TutorAvailabilityWindow {
  day_of_week: number;
  start_time: string;
  end_time: string;
}

export interface TutorAvailability {
  tutor_number: string;
  availability_mode: string;
  availability: TutorAvailabilityWindow[];
}

export const DAY_OF_WEEK_LABELS: Record<number, string> = {
  1: 'Monday',
  2: 'Tuesday',
  3: 'Wednesday',
  4: 'Thursday',
  5: 'Friday',
  6: 'Saturday',
  7: 'Sunday',
};

export const WEEKDAY_OPTIONS = [1, 2, 3, 4, 5].map((day) => ({
  value: String(day),
  label: DAY_OF_WEEK_LABELS[day],
}));

export const DEFAULT_PREFERENCE_START_TIME = '08:00';
export const DEFAULT_PREFERENCE_END_TIME = '17:00';

export function formatTime12Hour(hhmm: string): string {
  const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(hhmm.trim());
  if (!match) return hhmm;
  const hour24 = Number(match[1]);
  const minutes = match[2];
  const period = hour24 >= 12 ? 'PM' : 'AM';
  const hour12 = hour24 % 12 === 0 ? 12 : hour24 % 12;
  return `${hour12}:${minutes} ${period}`;
}

export function getTimeOptions12Hour(...extraValues: string[]): { value: string; label: string }[] {
  const values = new Set<string>();
  for (let hour = 7; hour <= 22; hour += 1) {
    values.add(`${String(hour).padStart(2, '0')}:00`);
    if (hour < 22) {
      values.add(`${String(hour).padStart(2, '0')}:30`);
    }
  }
  for (const extra of extraValues) {
    if (/^([01]\d|2[0-3]):([0-5]\d)$/.test(extra)) {
      values.add(extra);
    }
  }
  return Array.from(values)
    .sort((a, b) => a.localeCompare(b))
    .map((value) => ({ value, label: formatTime12Hour(value) }));
}

const invalid = (): never => {
  throw new Error('The tutor availability response is invalid. Please try again.');
};

const asObject = (value: unknown): Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : invalid();

const asText = (value: unknown): string =>
  typeof value === 'string' && value.trim() ? value.trim() : invalid();

const asDay = (value: unknown): number =>
  typeof value === 'number' && Number.isSafeInteger(value) && value >= 1 && value <= 7 ? value : invalid();

const normalizeTime = (value: unknown): string => {
  if (typeof value !== 'string') return invalid();
  const match = /^(\d{2}:\d{2})(?::\d{2})?$/.exec(value.trim());
  if (!match) return invalid();
  const [hours, minutes] = match[1].split(':').map(Number);
  if (hours < 0 || hours > 23 || minutes < 0 || minutes > 59) return invalid();
  return match[1];
};

export function parseTutorAvailability(value: unknown): TutorAvailability {
  const response = asObject(value);
  if (response.success !== true) {
    throw new Error(
      typeof response.message === 'string' && response.message.trim()
        ? response.message
        : 'Could not retrieve tutor availability.',
    );
  }
  const data = asObject(response.data);
  if (!Array.isArray(data.availability)) return invalid();
  return {
    tutor_number: asText(data.tutor_number),
    availability_mode: asText(data.availability_mode),
    availability: data.availability.map((item) => {
      const entry = asObject(item);
      return {
        day_of_week: asDay(entry.day_of_week),
        start_time: normalizeTime(entry.start_time),
        end_time: normalizeTime(entry.end_time),
      };
    }),
  };
}

export function prepareTutorAvailability(windows: TutorAvailabilityWindow[]): TutorAvailabilityWindow[] {
  if (!Array.isArray(windows)) throw new Error('Availability windows must be a list.');
  const normalized = windows.map((window) => {
    if (!Number.isSafeInteger(window.day_of_week) || window.day_of_week < 1 || window.day_of_week > 7) {
      throw new Error('Choose a valid day from Monday to Sunday.');
    }
    const startMatch = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(window.start_time.trim());
    const endMatch = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(window.end_time.trim());
    if (!startMatch || !endMatch) {
      throw new Error(`Enter valid HH:MM times for ${DAY_OF_WEEK_LABELS[window.day_of_week]}.`);
    }
    const start = window.start_time.trim();
    const end = window.end_time.trim();
    if (start >= end) {
      throw new Error(`End time must be after start time on ${DAY_OF_WEEK_LABELS[window.day_of_week]}.`);
    }
    return { day_of_week: window.day_of_week, start_time: start, end_time: end };
  });

  const sorted = [...normalized].sort(
    (a, b) => a.day_of_week - b.day_of_week || a.start_time.localeCompare(b.start_time),
  );
  for (let i = 1; i < sorted.length; i += 1) {
    const prev = sorted[i - 1];
    const curr = sorted[i];
    if (prev.day_of_week === curr.day_of_week && curr.start_time < prev.end_time) {
      throw new Error(`Time windows on ${DAY_OF_WEEK_LABELS[curr.day_of_week]} cannot overlap.`);
    }
  }
  return sorted;
}

export function sortTutorAvailability(windows: TutorAvailabilityWindow[]): TutorAvailabilityWindow[] {
  return [...windows].sort(
    (a, b) =>
      a.day_of_week - b.day_of_week ||
      a.start_time.localeCompare(b.start_time) ||
      a.end_time.localeCompare(b.end_time),
  );
}
