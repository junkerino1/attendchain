import type { AttendanceRecordStaff, Filters, RecordPage } from './attendance';
import type { CourseClass } from './courseAssignments';

export interface ClassAttendanceSummary {
  total: number;
  attended: number;
  present: number;
  late: number;
  excused: number;
  absent: number;
  pending: number;
  rate: number | null;
}

const MAX_RECORD_PAGES = 50;
const PER_PAGE = 100;

const normalize = (value?: string | null): string =>
  typeof value === 'string' ? value.trim().toUpperCase() : '';

/** Fetches all pages of attendance records within a safe upper page bound. */
export async function fetchAllAttendanceRecords(
  fetchPage: (filters: Filters, signal?: AbortSignal) => Promise<RecordPage>,
  signal?: AbortSignal,
): Promise<AttendanceRecordStaff[]> {
  const firstPage = await fetchPage({ page: 1, per_page: PER_PAGE }, signal);
  const allRecords = Array.isArray(firstPage?.records) ? [...firstPage.records] : [];
  const rawLastPage = Number(firstPage?.pagination?.last_page ?? 1);
  const lastPage = Number.isFinite(rawLastPage)
    ? Math.max(1, Math.min(Math.trunc(rawLastPage), MAX_RECORD_PAGES))
    : 1;

  for (let page = 2; page <= lastPage; page += 1) {
    if (signal?.aborted) break;
    const nextPage = await fetchPage({ page, per_page: PER_PAGE }, signal);
    if (Array.isArray(nextPage?.records)) {
      allRecords.push(...nextPage.records);
    }
  }

  return allRecords;
}

/** Aggregates attendance records for a specific course class into counts and attendance rate. */
export function summarizeClassAttendance(
  records: AttendanceRecordStaff[],
  courseCode: string,
  courseClass: Pick<CourseClass, 'class_code' | 'class_type'>,
): ClassAttendanceSummary {
  const targetCourse = normalize(courseCode);
  const targetClass = normalize(courseClass.class_code);
  const targetType = normalize(courseClass.class_type);

  let present = 0;
  let late = 0;
  let excused = 0;
  let absent = 0;
  let pending = 0;

  for (const record of records) {
    if (!record || typeof record !== 'object') continue;
    if (targetCourse && normalize(record.course_code) !== targetCourse) continue;
    if (normalize(record.class_code) !== targetClass) continue;

    const recordType = normalize(record.class_type);
    if (targetType && recordType && recordType !== targetType) continue;

    const status = (record.attendance_status ?? record.outcome ?? '').toString().trim().toLowerCase();
    if (!status || status === 'unresolved' || status === 'not_recorded') continue;

    if (status === 'present') present += 1;
    else if (status === 'late') late += 1;
    else if (status === 'excused') excused += 1;
    else if (status === 'absent') absent += 1;
    else continue;

    if (status !== 'excused' && record.verification_status === 'pending') pending += 1;
  }

  const attended = present + late;
  const total = attended + absent;

  return {
    total,
    attended,
    present,
    late,
    excused,
    absent,
    pending,
    rate: total > 0 ? (attended / total) * 100 : null,
  };
}
