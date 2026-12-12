import type { Filters } from './attendance';

/** The academic day follows Malaysia time regardless of the device timezone. */
export function malaysiaDay(timestamp: number): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kuala_Lumpur', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(timestamp);
  const part = (type: Intl.DateTimeFormatPartTypes) => parts.find(value => value.type === type)?.value;
  return `${part('year')}-${part('month')}-${part('day')}`;
}

/** Apply the date before the API paginates; the roster retains its full date range. */
export function sessionDateFilters(filters: Filters, todayOnly: boolean, day: string): Filters {
  return todayOnly ? { ...filters, date_from: day, date_to: day } : filters;
}