export interface TimetableDraftResult {
  draft_id: number;
  version: number;
  scheduled_sessions?: number;
  unscheduled_sessions?: number;
}

export interface ConfirmedOfferingClass {
  class_id: number;
  class_code: string;
  class_type: string;
  hours: number;
  sessions_per_week: number;
  tutor_number: string | null;
  tutor_name: string | null;
  academic_group_ids: number[];
}

export interface ConfirmedOffering {
  offering_code: string;
  term: string;
  academic_level: string[];
  staff_assigned: boolean;
  classes: ConfirmedOfferingClass[];
}

export interface ConfirmOfferingsResult {
  term: string;
  created_count: number;
  message: string;
  offerings: ConfirmedOffering[];
}

const invalidOfferings = (): never => {
  throw new Error('The offerings response is invalid. Please try again.');
};
const asObj = (value: unknown): Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : invalidOfferings();
const asStr = (value: unknown): string =>
  typeof value === 'string' && value.trim() ? value : invalidOfferings();
const asNonNegInt = (value: unknown): number =>
  typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : invalidOfferings();
const asPosInt = (value: unknown): number =>
  typeof value === 'number' && Number.isSafeInteger(value) && value >= 1 ? value : invalidOfferings();
const asFiniteNum = (value: unknown): number =>
  typeof value === 'number' && Number.isFinite(value) && value >= 0 ? value : invalidOfferings();
const asArr = (value: unknown): unknown[] => (Array.isArray(value) ? value : invalidOfferings());

export function parseConfirmOfferings(value: unknown): ConfirmOfferingsResult {
  const response = asObj(value);
  if (response.success !== true) {
    throw new Error(
      typeof response.message === 'string' && response.message.trim()
        ? response.message
        : 'Could not confirm course offerings.',
    );
  }
  const data = asObj(response.data);
  const offerings = asArr(data.offerings).map((entry) => {
    const item = asObj(entry);
    if (typeof item.staff_assigned !== 'boolean') return invalidOfferings();
    return {
      offering_code: asStr(item.offering_code),
      term: asStr(item.term),
      academic_level: asArr(item.academic_level).map(asStr),
      staff_assigned: item.staff_assigned,
      classes: asArr(item.classes).map((cls) => {
        const classItem = asObj(cls);
        return {
          class_id: asPosInt(classItem.class_id),
          class_code: asStr(classItem.class_code),
          class_type: asStr(classItem.class_type),
          hours: asFiniteNum(classItem.hours),
          sessions_per_week: asPosInt(classItem.sessions_per_week),
          tutor_number: classItem.tutor_number == null ? null : asStr(classItem.tutor_number),
          tutor_name: classItem.tutor_name == null ? null : asStr(classItem.tutor_name),
          academic_group_ids: asArr(classItem.academic_group_ids).map(asPosInt),
        };
      }),
    };
  });
  return {
    term: asStr(data.term),
    created_count: asNonNegInt(data.created_count),
    message:
      typeof response.message === 'string' && response.message.trim()
        ? response.message
        : 'Course offerings confirmed successfully.',
    offerings,
  };
}

export function parseTimetableOptions(value: unknown, key: 'term_codes' | 'academic_levels'): string[] {
  const result = value as { success?: boolean; message?: string; data?: Record<string, unknown> } | null;
  if (!result || result.success !== true) throw new Error(result?.message || 'Could not load timetable options.');
  const options = result.data?.[key];
  if (!Array.isArray(options) || options.some((item) => typeof item !== 'string' || !item.trim())) {
    throw new Error('The timetable options response is invalid. Please try again.');
  }
  return [...new Set(options as string[])];
}

export function prepareDraftInput(term: string, level: string, terms: string[], levels: string[]) {
  if (!terms.includes(term)) throw new Error('Choose a term from the list.');
  if (level && !levels.includes(level)) throw new Error('Choose an academic level from the list.');
  return { term_code: term, ...(level ? { academic_level: level } : {}) };
}
