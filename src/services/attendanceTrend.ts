import type { AttendanceRecord } from './attendance';

export type TrendRecord = Pick<AttendanceRecord,
  'session_date' | 'attendance_status' | 'outcome' | 'official_reportable' | 'verification_status' | 'demonstration'
>;
export type TrendPeriod = 'day' | 'week' | 'month';
export type TrendRange = { from: string; to: string };
type Counts = { total: number; attended: number; late: number };
export type TrendBucket = Counts & TrendRange;

const date = (value: string) => new Date(`${value.slice(0, 10)}T00:00:00Z`);
export const dateKey = (value: Date) => value.toISOString().slice(0, 10);
const shiftDays = (value: Date, days: number) => {
  const next = new Date(value);
  next.setUTCDate(next.getUTCDate() + days);
  return next;
};

export function initialTrendRange(term?: { start_date?: string; end_date?: string }): TrendRange {
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Kuala_Lumpur' })
    .format(new Date());
  const start = term?.start_date?.slice(0, 10);
  const end = term?.end_date?.slice(0, 10);
  const to = end && end < today ? end : today;
  const from = dateKey(shiftDays(date(to), -55));
  return { from: start && start > from ? start : from, to };
}

export function isTrendDate(value: string): boolean {
  return /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(date(value).getTime())
    && dateKey(date(value)) === value;
}

function bucketStart(day: Date, period: TrendPeriod): Date {
  if (period === 'month') return new Date(Date.UTC(day.getUTCFullYear(), day.getUTCMonth(), 1));
  if (period === 'week') return shiftDays(day, -((day.getUTCDay() + 6) % 7));
  return day;
}

function nextBucket(day: Date, period: TrendPeriod): Date {
  if (period === 'month') return new Date(Date.UTC(day.getUTCFullYear(), day.getUTCMonth() + 1, 1));
  return shiftDays(day, period === 'week' ? 7 : 1);
}

export function buildAttendanceTrend(records: TrendRecord[], range: TrendRange, period: TrendPeriod): TrendBucket[] {
  const buckets = new Map<string, TrendBucket>();
  for (let day = bucketStart(date(range.from), period); dateKey(day) <= range.to; day = nextBucket(day, period)) {
    const key = dateKey(day);
    const last = dateKey(shiftDays(nextBucket(day, period), -1));
    buckets.set(key, {
      from: key < range.from ? range.from : key,
      to: last > range.to ? range.to : last,
      total: 0, attended: 0, late: 0,
    });
  }

  for (const record of records) {
    const day = record.session_date?.slice(0, 10) ?? '';
    const outcome = record.attendance_status ?? record.outcome;
    if (record.official_reportable !== true || record.verification_status !== 'verified'
        || record.demonstration || !isTrendDate(day) || day < range.from || day > range.to
        || !outcome || !['present', 'late', 'absent'].includes(outcome)) continue;

    const bucket = buckets.get(dateKey(bucketStart(date(day), period)));
    if (!bucket) continue;
    bucket.total += 1;
    if (outcome !== 'absent') bucket.attended += 1;
    if (outcome === 'late') bucket.late += 1;
  }

  return Array.from(buckets.values());
}

export function trendPercentage(count: number, total: number): number | null {
  return total > 0 ? Math.round(count / total * 10000) / 100 : null;
}

export function formatTrendDate(value: string, monthOnly = false): string {
  return new Intl.DateTimeFormat('en-GB', {
    ...(monthOnly ? { month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' }),
    timeZone: 'UTC',
  }).format(date(value));
}
