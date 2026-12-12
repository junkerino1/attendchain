import type { Term } from './attendance';

/** Academic weeks are seven-day blocks from the semester start, clipped to its end. */
export function sessionWeeks(term?: Term) {
  if (!term) return [];
  const start = Date.parse(`${term.start_date}T00:00:00Z`);
  const end = Date.parse(`${term.end_date}T00:00:00Z`);
  if (!Number.isFinite(start) || !Number.isFinite(end) || end < start) return [];
  return Array.from({ length: Math.ceil((end - start + 86400000) / 604800000) }, (_, index) => ({
    week: index + 1,
    from: new Date(start + index * 604800000).toISOString().slice(0, 10),
    to: new Date(Math.min(end, start + index * 604800000 + 518400000)).toISOString().slice(0, 10),
  }));
}
