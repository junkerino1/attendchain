export interface TimetableDraftResult {
  draft_id: number;
  version: number;
  scheduled_sessions?: number;
  unscheduled_sessions?: number;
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
