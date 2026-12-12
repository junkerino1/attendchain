import type { AttendanceRecord, Filters, RecordPage } from './attendance';

export const canSelectForVerification = (record: AttendanceRecord) => record.outcome !== null && record.outcome !== 'excused' && record.verification_status === 'pending';

/** Select all matching pending rows across pages, without accepting an incomplete or shifting roster. */
export async function loadVerificationSelection(fetchPage: (filters: Filters, signal: AbortSignal) => Promise<RecordPage>, signal: AbortSignal): Promise<AttendanceRecord[]> {
  const first = await fetchPage({ page: 1, per_page: 100 }, signal);
  if (first.pagination.last_page > 100) throw new Error('Narrow the student filters before selecting all.');
  const records = [...first.records];
  for (let page = 2; page <= first.pagination.last_page; page++) {
    const next = await fetchPage({ page, per_page: 100 }, signal);
    if (next.pagination.total !== first.pagination.total || next.pagination.current_page !== page) throw new Error('The roster changed. Refresh and select the students again.');
    records.push(...next.records);
  }
  if (records.length !== first.pagination.total || new Set(records.map(record => record.id)).size !== records.length) throw new Error('The roster changed. Refresh and select the students again.');
  const pending = records.filter(canSelectForVerification);
  if (pending.length > 1000) throw new Error('Narrow the student filters before selecting all.');
  return pending;
}
